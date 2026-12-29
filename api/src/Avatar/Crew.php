<?php
declare(strict_types=1);

namespace App\Avatar;

use App\Clock;
use App\Http\ApiException;
use PDO;

/**
 * The avatar game's earning side: game points, rank days, and the things a kid reaches (avatar opened, gifts, ranks).
 *
 *  - Game points are their own add-only history (game_point_entries). The balance is always added up, and may go
 *    below zero only because an approval was undone after the points were spent. They never touch ledger_entries.
 *  - A rank day is an UNLOCKED household day with at least one approved chore (chore_instances.counts_for_day),
 *    plus any adjustment by a parent. Days are counted fresh every time.
 *  - Milestones are written down when reached and are never taken away, except that a parent can lower a rank.
 */
final class Crew
{
    public const STAR_EVERY = 30;

    public function __construct(private PDO $pdo, private Clock $clock, private Catalog $catalog) {}

    public function kid(int $kidId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, avatar_enabled, avatar_enabled_at FROM kids WHERE id = ?');
        $stmt->execute([$kidId]);
        return $stmt->fetch() ?: throw new ApiException(404, 'Kid not found.');
    }

    // ---- approvals ---------------------------------------------------------------------------------

    /** Called by InstanceService::onApproved for every approval. $i is the instance row; $day is the day it counts for. */
    public function onApproved(array $i, string $day, ?int $parentId): void
    {
        $kid = $this->kid((int) $i['kid_id']);
        if ($kid['avatar_enabled_at'] === null) {
            return; // never turned on
        }
        // Rank days keep counting while the avatar is off; game points don't.
        $this->pdo->prepare('UPDATE chore_instances SET counts_for_day = ? WHERE id = ?')->execute([$day, $i['id']]);
        $points = (int) ($i['game_points'] ?? 0);
        if ((int) $kid['avatar_enabled'] === 1 && $points > 0 && $this->earnedBy((int) $i['id']) <= 0) {
            $this->append((int) $i['kid_id'], $points, 'earn', ['chore_instance_id' => (int) $i['id'], 'parent_id' => $parentId]);
        }
    }

    /** An approval was undone: take its game points back (even below zero). Never refuses. */
    public function onUndone(int $kidId, int $instanceId, int $parentId): void
    {
        $this->pdo->prepare('UPDATE chore_instances SET counts_for_day = NULL WHERE id = ?')->execute([$instanceId]);
        $points = $this->earnedBy($instanceId);
        if ($points > 0) {
            $this->append($kidId, -$points, 'earn_undone', ['chore_instance_id' => $instanceId, 'parent_id' => $parentId]);
        }
    }

    private function earnedBy(int $instanceId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM game_point_entries WHERE chore_instance_id = ?');
        $stmt->execute([$instanceId]);
        return (int) $stmt->fetchColumn();
    }

    // ---- game points ---------------------------------------------------------------------------------

    public function append(int $kidId, int $amount, string $type, array $ref = []): void
    {
        $this->pdo->prepare(
            'INSERT INTO game_point_entries (kid_id, amount, entry_type, chore_instance_id, purchase_id, note, parent_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$kidId, $amount, $type, $ref['chore_instance_id'] ?? null, $ref['purchase_id'] ?? null,
            $ref['note'] ?? null, $ref['parent_id'] ?? null, $this->clock->nowSql()]);
    }

    public function balance(int $kidId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM game_point_entries WHERE kid_id = ?');
        $stmt->execute([$kidId]);
        return (int) $stmt->fetchColumn();
    }

    /** Recent game point changes in plain words, newest first. */
    public function activity(int $kidId, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.amount, e.entry_type, e.note, e.created_at, c.title, p.item_key FROM game_point_entries e
             LEFT JOIN chore_instances i ON i.id = e.chore_instance_id LEFT JOIN chores c ON c.id = i.chore_id
             LEFT JOIN kid_purchases p ON p.id = e.purchase_id
             WHERE e.kid_id = ? ORDER BY e.id DESC LIMIT ' . $limit
        );
        $stmt->execute([$kidId]);
        return array_map(function ($e) {
            $amount = (int) $e['amount'];
            $what = match ($e['entry_type']) {
                'earn' => $e['title'] ?? 'A chore',
                'earn_undone' => 'Approval undone: ' . ($e['title'] ?? 'a chore'),
                'purchase' => 'Bought ' . $this->catalog->name($e['item_key']),
                'refund' => 'Refunded ' . $this->catalog->name($e['item_key']),
                default => 'A parent: ' . $e['note'],
            };
            return ['amount' => $amount, 'text' => $what . ', ' . ($amount < 0 ? '−' . -$amount : '+' . $amount), 'at' => $e['created_at']];
        }, $stmt->fetchAll());
    }

    // ---- rank days and milestones ---------------------------------------------------------------------

    public function days(int $kidId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT i.counts_for_day) FROM chore_instances i
             JOIN kid_days d ON d.kid_id = i.kid_id AND d.local_date = i.counts_for_day AND d.status = 'unlocked'
             WHERE i.kid_id = ? AND i.status = 'approved'"
        );
        $stmt->execute([$kidId]);
        $counted = (int) $stmt->fetchColumn();
        $adj = $this->pdo->prepare('SELECT COALESCE(SUM(days), 0) FROM rank_day_adjustments WHERE kid_id = ?');
        $adj->execute([$kidId]);
        return max(0, $counted + (int) $adj->fetchColumn());
    }

    /** Write down anything newly reached. Safe to call any time, as often as you like. */
    public function check(int $kidId): void
    {
        if ($this->kid($kidId)['avatar_enabled_at'] === null) {
            return;
        }
        $days = $this->days($kidId);
        $approved = $this->pdo->prepare("SELECT 1 FROM chore_instances WHERE kid_id = ? AND status = 'approved' AND counts_for_day IS NOT NULL LIMIT 1");
        $approved->execute([$kidId]);
        $reached = [];
        // The first approved chore opens the avatar, before the day unlocks. So do days added by a parent.
        if ($approved->fetchColumn() || $days > 0) {
            $reached[] = 'avatar';
        }
        foreach ($this->catalog->data()['items'] as $item) {
            if ($item['access'] === 'gift' && $days >= $item['giftDay']) {
                $reached[] = 'gift:' . $item['key'];
            }
        }
        $ranks = $this->catalog->data()['ranks'];
        foreach ($ranks as $n => $rank) {
            if ($n > 0 && $days >= $rank['days']) {
                $reached[] = "rank:$n";
            }
        }
        $top = $ranks[count($ranks) - 1]['days'];
        for ($star = 1; $days >= $top + $star * self::STAR_EVERY; $star++) {
            $reached[] = "star:$star";
        }

        $have = $this->milestones($kidId);
        $now = $this->clock->nowSql();
        // Gifts in the order their days come, so messages that pile up show oldest first.
        foreach ($this->inOrder($reached) as $m) {
            if (!isset($have[$m])) {
                $this->pdo->prepare('INSERT INTO kid_milestones (kid_id, milestone, reached_at) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE milestone = VALUES(milestone)')->execute([$kidId, $m, $now]);
            } elseif ($have[$m]['revoked_at'] !== null) {
                $this->pdo->prepare('UPDATE kid_milestones SET revoked_at = NULL, seen_at = NULL, reached_at = ? WHERE id = ?')->execute([$now, $have[$m]['id']]);
            }
        }
    }

    private function inOrder(array $milestones): array
    {
        $day = function (string $m): int {
            [$type, $key] = explode(':', $m . ':');
            $ranks = $this->catalog->data()['ranks'];
            return match ($type) {
                'avatar' => 0,
                'gift' => $this->catalog->item($key)['giftDay'],
                'rank' => $ranks[(int) $key]['days'],
                default => $ranks[count($ranks) - 1]['days'] + (int) $key * self::STAR_EVERY,
            };
        };
        usort($milestones, fn ($a, $b) => $day($a) <=> $day($b));
        return $milestones;
    }

    /** @return array<string,array> milestone => row */
    public function milestones(int $kidId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM kid_milestones WHERE kid_id = ? ORDER BY reached_at, id');
        $stmt->execute([$kidId]);
        return array_column($stmt->fetchAll(), null, 'milestone');
    }

    /** The highest rank held (an index into the catalog's ranks). */
    public function rank(array $milestones): int
    {
        $rank = 0;
        foreach ($milestones as $m => $row) {
            if ($row['revoked_at'] === null && str_starts_with($m, 'rank:')) {
                $rank = max($rank, (int) substr($m, 5));
            }
        }
        return $rank;
    }

    public function stars(array $milestones): int
    {
        return count(array_filter($milestones, fn ($row) => $row['revoked_at'] === null && str_starts_with($row['milestone'], 'star:')));
    }

    /** A parent adds or removes rank days, with a note. Only this can lower a rank. */
    public function adjustDays(int $kidId, ?int $parentId, int $days, string $note): void
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 200) {
            throw new ApiException(422, 'Add a short note (up to 200 characters).');
        }
        if ($days === 0 || abs($days) > 1000) {
            throw new ApiException(422, 'Enter how many days to add or take away.');
        }
        if ($this->days($kidId) + $days < 0) {
            throw new ApiException(422, "Rank days can't go below zero.");
        }
        $this->pdo->prepare('INSERT INTO rank_day_adjustments (kid_id, days, note, parent_id, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$kidId, $days, $note, $parentId, $this->clock->nowSql()]);
        if ($days < 0) {
            $now = $this->days($kidId);
            $ranks = $this->catalog->data()['ranks'];
            $top = $ranks[count($ranks) - 1]['days'];
            foreach ($this->milestones($kidId) as $m => $row) {
                [$type, $n] = explode(':', $m . ':');
                $needs = $type === 'rank' ? $ranks[(int) $n]['days'] : ($type === 'star' ? $top + (int) $n * self::STAR_EVERY : 0);
                if ($needs > $now && $row['revoked_at'] === null) {
                    $this->pdo->prepare('UPDATE kid_milestones SET revoked_at = ? WHERE id = ?')->execute([$this->clock->nowSql(), $row['id']]);
                }
            }
        }
        $this->check($kidId);
    }

    // ---- messages ------------------------------------------------------------------------------------

    /** The oldest message the kid hasn't seen (one at a time), or null. */
    public function news(int $kidId): ?array
    {
        foreach ($this->milestones($kidId) as $m => $row) {
            if ($row['seen_at'] !== null || $row['revoked_at'] !== null) {
                continue;
            }
            [$type, $key] = explode(':', $m . ':');
            $gift = $type === 'gift' ? mb_strtolower($this->catalog->name($key)) : '';
            $text = match ($type) {
                'avatar' => 'Your avatar is ready to build!',
                'gift' => 'New gift: ' . (preg_match('/^[aeiou]/', $gift) ? 'an ' : 'a ') . $gift . '!',
                'rank' => 'You made ' . $this->catalog->rankName((int) $key) . '!',
                default => 'You earned a star!',
            };
            return ['key' => $m, 'type' => $type, 'text' => $text, 'item' => $type === 'gift' ? $key : null];
        }
        return null;
    }

    public function seen(int $kidId, string $milestone): void
    {
        $this->pdo->prepare('UPDATE kid_milestones SET seen_at = ? WHERE kid_id = ? AND milestone = ? AND seen_at IS NULL')
            ->execute([$this->clock->nowSql(), $kidId, $milestone]);
    }

    /** The saved avatar, or null before it is built. */
    public function look(int $kidId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT look FROM kid_looks WHERE kid_id = ?');
        $stmt->execute([$kidId]);
        $json = $stmt->fetchColumn();
        return $json === false ? null : json_decode($json, true);
    }

    /** What the kid's home screen needs. Just {on: false} when the avatar is off, so the screen looks as before. */
    public function home(int $kidId): array
    {
        if ((int) $this->kid($kidId)['avatar_enabled'] !== 1) {
            return ['on' => false];
        }
        $this->check($kidId);
        return [
            'on' => true,
            'unlocked' => isset($this->milestones($kidId)['avatar']),
            'look' => $this->look($kidId),
            'balance' => $this->balance($kidId),
            'news' => $this->news($kidId),
        ];
    }
}
