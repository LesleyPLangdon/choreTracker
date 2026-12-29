<?php
declare(strict_types=1);

namespace App\Avatar;

use App\Clock;
use App\Http\ApiException;
use App\Money\Locks;
use PDO;

/**
 * Buying, refunding, and saving the avatar. The server decides everything: prices come from the catalog, never from
 * the request; free items are owned by rule (never from a saved list); every change locks the kid first.
 */
final class Shop
{
    public const FANTASY = 'fantasy';

    public function __construct(private PDO $pdo, private Clock $clock, private Catalog $catalog, private Crew $crew) {}

    /** @return list<array> purchases not refunded, newest first */
    public function purchases(int $kidId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM kid_purchases WHERE kid_id = ? AND refunded_at IS NULL ORDER BY id DESC');
        $stmt->execute([$kidId]);
        return array_map(fn ($p) => [
            'id' => (int) $p['id'], 'item' => $p['item_key'], 'name' => $this->catalog->name($p['item_key']),
            'price' => (int) $p['price'], 'at' => $p['purchased_at'],
        ], $stmt->fetchAll());
    }

    /** Item keys the kid owns: free items, gifts reached, and purchases ('fantasy' for fantasy skin). @return list<string> */
    public function owned(int $kidId): array
    {
        $milestones = $this->crew->milestones($kidId);
        $bought = array_column($this->purchases($kidId), 'item');
        $owned = in_array(self::FANTASY, $bought, true) ? [self::FANTASY] : [];
        foreach ($this->catalog->data()['items'] as $item) {
            if ($item['access'] === 'free' || isset($milestones['gift:' . $item['key']]) || in_array($item['key'], $bought, true)) {
                $owned[] = $item['key'];
            }
        }
        return $owned;
    }

    public function buy(int $kidId, string $key): void
    {
        Locks::kid($this->pdo, $kidId, function () use ($kidId, $key) {
            $this->requireOpen($kidId);
            if ($key === self::FANTASY) {
                ['price' => $price, 'rank' => $rank] = $this->catalog->data()['fantasy'];
            } else {
                $item = $this->catalog->item($key);
                if (!$item || $item['access'] !== 'buy') {
                    throw new ApiException(422, "That isn't for sale.");
                }
                ['price' => $price, 'rank' => $rank] = $item;
            }
            if (in_array($key, $this->owned($kidId), true)) {
                throw new ApiException(409, 'You already have that.');
            }
            if ($this->crew->rank($this->crew->milestones($kidId)) < $rank) {
                throw new ApiException(403, 'That unlocks at ' . $this->catalog->rankName($rank) . '.');
            }
            $short = $price - $this->crew->balance($kidId);
            if ($short > 0) {
                throw new ApiException(409, "You need $short more game points.");
            }
            $this->pdo->prepare('INSERT INTO kid_purchases (kid_id, item_key, price, purchased_at) VALUES (?, ?, ?, ?)')
                ->execute([$kidId, $key, $price, $this->clock->nowSql()]);
            $this->crew->append($kidId, -$price, 'purchase', ['purchase_id' => (int) $this->pdo->lastInsertId()]);
        });
    }

    /** A parent gives the points back and takes the item away (the starter piece, or nothing, takes its place). */
    public function refund(int $kidId, int $parentId, int $purchaseId): void
    {
        Locks::kid($this->pdo, $kidId, function () use ($kidId, $parentId, $purchaseId) {
            $stmt = $this->pdo->prepare('SELECT * FROM kid_purchases WHERE id = ? AND kid_id = ? AND refunded_at IS NULL');
            $stmt->execute([$purchaseId, $kidId]);
            $p = $stmt->fetch() ?: throw new ApiException(404, 'That purchase was not found (it may already be refunded).');
            $this->pdo->prepare('UPDATE kid_purchases SET refunded_at = ?, refunded_by_parent_id = ? WHERE id = ?')
                ->execute([$this->clock->nowSql(), $parentId, $purchaseId]);
            $this->crew->append($kidId, (int) $p['price'], 'refund', ['purchase_id' => $purchaseId, 'parent_id' => $parentId]);

            $look = $this->crew->look($kidId);
            if ($look === null) {
                return;
            }
            if ($p['item_key'] === self::FANTASY) {
                $look['fantasy'] = null;
            }
            foreach ($look['wear'] as $slot => $worn) {
                if ($worn === $p['item_key']) {
                    $look['wear'][$slot] = $this->catalog->data()['starterOutfit'][$slot] ?? null;
                }
            }
            unset($look['colors'][$p['item_key']]);
            $this->store($kidId, $look);
        });
    }

    public function saveLook(int $kidId, mixed $look): array
    {
        return Locks::kid($this->pdo, $kidId, function () use ($kidId, $look) {
            $this->requireOpen($kidId);
            $clean = $this->clean($look, $this->owned($kidId));
            $this->store($kidId, $clean);
            $this->crew->seen($kidId, 'avatar'); // building it is seeing the message
            return $clean;
        });
    }

    private function store(int $kidId, array $look): void
    {
        $this->pdo->prepare(
            'INSERT INTO kid_looks (kid_id, look, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE look = VALUES(look), updated_at = VALUES(updated_at)'
        )->execute([$kidId, json_encode($look, JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT), $this->clock->nowSql()]);
    }

    /** The avatar opens at the first approved chore. */
    private function requireOpen(int $kidId): void
    {
        if ((int) $this->crew->kid($kidId)['avatar_enabled'] !== 1) {
            throw new ApiException(403, 'The avatar is turned off.');
        }
        if (!isset($this->crew->milestones($kidId)['avatar'])) {
            throw new ApiException(403, 'Your first approved chore unlocks your avatar.');
        }
    }

    /** Checks every part of a look against the catalog and what the kid owns; returns only known fields. */
    private function clean(mixed $in, array $owned): array
    {
        $c = $this->catalog->data();
        $bad = fn (string $why = "That avatar couldn't be saved. Reload and try again.") => new ApiException(422, $why);
        if (!is_array($in) || !is_array($in['wear'] ?? null)) {
            throw $bad();
        }
        $index = fn (mixed $v, array $list) => is_int($v) && $v >= 0 && $v < count($list) ? $v : throw $bad();
        $oneOf = fn (mixed $v, array $list) => is_string($v) && in_array($v, $list, true) ? $v : throw $bad();

        $fantasy = $in['fantasy'] ?? null;
        if ($fantasy !== null) {
            $fantasy = $index($fantasy, $c['fantasy']['colors']);
            if (!in_array(self::FANTASY, $owned, true)) {
                throw $bad("You don't have fantasy skin yet.");
            }
        }
        $wear = [];
        foreach ($c['slots'] as $slot) {
            $key = $in['wear'][$slot['key']] ?? null;
            if ($key === null) {
                if (!$slot['canBeEmpty']) {
                    throw $bad();
                }
                $wear[$slot['key']] = null;
                continue;
            }
            $item = is_string($key) ? $this->catalog->item($key) : null;
            if (!$item || $item['slot'] !== $slot['key']) {
                throw $bad();
            }
            if (!in_array($key, $owned, true)) {
                throw $bad("You don't have the " . mb_strtolower($item['name']) . ' yet.');
            }
            $wear[$slot['key']] = $key;
        }
        // Colors belong to the item, so they come back when it is worn again. Only owned items are remembered.
        $colors = [];
        foreach (is_array($in['colors'] ?? null) ? $in['colors'] : [] as $key => $zones) {
            $item = $this->catalog->item((string) $key);
            if (!$item || !is_array($zones) || !in_array($key, $owned, true)) {
                continue;
            }
            foreach ($item['zones'] as $zone) {
                if (isset($zones[$zone])) {
                    $colors[$key][$zone] = $index($zones[$zone], $c['palettes'][$item['palette']]);
                }
            }
        }
        return [
            'body' => $index($in['body'] ?? null, $c['bodies']),
            'skin' => $oneOf($in['skin'] ?? null, array_column($c['skins'], 'key')),
            'fantasy' => $fantasy,
            'face' => $oneOf($in['face'] ?? null, $c['faces']),
            'eye' => $index($in['eye'] ?? null, $c['eyeColors']),
            'hair' => $oneOf($in['hair'] ?? null, array_column($c['hairstyles'], 'key')),
            'hairColor' => $index($in['hairColor'] ?? null, $c['hairColors']),
            'wear' => $wear,
            'colors' => $colors,
        ];
    }
}
