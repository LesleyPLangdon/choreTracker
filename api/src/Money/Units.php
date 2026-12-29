<?php
declare(strict_types=1);

namespace App\Money;

use App\Clock;
use App\Http\ApiException;
use PDO;

/**
 * A household's custom units (e.g. "Robux", "screen-time minutes"): create, rename, remove, and the central answer to
 * "is this currency key valid for this household?". A unit is referred to everywhere by its key ('unit:<id>'), never by
 * its name, so a rename shows up in all past history at once.
 */
final class Units
{
    public const MAX_NAME = 30;

    public function __construct(private PDO $pdo, private Clock $clock) {}

    /**
     * The household's custom units in the order they were created.
     * @return list<array{id:int, key:string, name:string, active:bool}>
     */
    public function list(int $householdId, bool $includeRemoved = false): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, active FROM custom_units WHERE household_id = ?' . ($includeRemoved ? '' : ' AND active = 1') . ' ORDER BY id');
        $stmt->execute([$householdId]);
        return array_map(fn ($r) => [
            'id' => (int) $r['id'], 'key' => Currency::unitKey((int) $r['id']), 'name' => $r['name'], 'active' => (bool) $r['active'],
        ], $stmt->fetchAll());
    }

    /** @return list<string> the keys a household can use for NEW chores, goals, and rewards: points, money, active units */
    public function activeKeys(int $householdId): array
    {
        return array_merge([Currency::POINTS, Currency::MONEY], array_column($this->list($householdId), 'key'));
    }

    /**
     * Check a currency key from a request. A custom unit must belong to this household. With $forNew (the default) it
     * must also still be active; payouts and adjustments of leftover balances pass $forNew = false so a removed unit
     * can still be paid out.
     */
    public function requireUsable(mixed $key, int $householdId, bool $forNew = true, string $message = 'Choose a valid unit.'): string
    {
        if (!Currency::wellFormed($key)) {
            throw new ApiException(422, $message);
        }
        $id = Currency::unitId($key);
        if ($id !== null) {
            $stmt = $this->pdo->prepare('SELECT active FROM custom_units WHERE id = ? AND household_id = ?');
            $stmt->execute([$id, $householdId]);
            $active = $stmt->fetchColumn();
            if ($active === false || ($forNew && (int) $active !== 1)) {
                throw new ApiException(422, $message);
            }
        }
        return $key;
    }

    /** @return array<string,string> key => name for points, money, and every custom unit (removed ones too) */
    public function names(int $householdId): array
    {
        $out = [Currency::POINTS => 'points', Currency::MONEY => 'money'];
        foreach ($this->list($householdId, true) as $u) {
            $out[$u['key']] = $u['name'];
        }
        return $out;
    }

    // ---- parent actions --------------------------------------------------------------------------------

    public function create(int $householdId, string $name): array
    {
        $name = $this->cleanName($name);
        $plan = $this->pdo->prepare('SELECT plan FROM households WHERE id = ?');
        $plan->execute([$householdId]);
        $max = Plans::maxCustomUnits((string) $plan->fetchColumn());
        $active = $this->list($householdId);
        if (count($active) >= $max) {
            throw new ApiException(403, $max === 1
                ? 'Your plan includes 1 custom unit. Remove it first to add a different one.'
                : "Your plan includes up to $max custom units. Remove one first to add another.");
        }
        $this->assertNameFree($householdId, $name, null, $active);
        $this->pdo->prepare('INSERT INTO custom_units (household_id, name, active, created_at) VALUES (?, ?, 1, ?)')
            ->execute([$householdId, $name, $this->clock->nowSql()]);
        $id = (int) $this->pdo->lastInsertId();
        return ['id' => $id, 'key' => Currency::unitKey($id), 'name' => $name, 'active' => true];
    }

    public function rename(int $householdId, int $unitId, string $name): array
    {
        $unit = $this->mine($householdId, $unitId);
        $name = $this->cleanName($name);
        if ((int) $unit['active'] === 1) {
            $this->assertNameFree($householdId, $name, $unitId, $this->list($householdId));
        }
        $this->pdo->prepare('UPDATE custom_units SET name = ? WHERE id = ?')->execute([$name, $unitId]);
        return ['id' => $unitId, 'key' => Currency::unitKey($unitId), 'name' => $name, 'active' => (int) $unit['active'] === 1];
    }

    /**
     * Remove works like removing a chore: the unit is hidden from new chores, goals, and rewards and its history is kept.
     * Refused while an active chore, an active reward, or a live goal (requested, active, or reached) uses it.
     */
    public function remove(int $householdId, int $unitId): void
    {
        $unit = $this->mine($householdId, $unitId);
        if ((int) $unit['active'] !== 1) {
            return;
        }
        $key = Currency::unitKey($unitId);
        $using = [];
        $queries = [
            ['chore', 'SELECT DISTINCT title FROM chores WHERE household_id = ? AND ? IN (currency, currency2) AND active = 1 ORDER BY title'],
            ['reward', 'SELECT name FROM rewards WHERE household_id = ? AND currency = ? AND active = 1 ORDER BY name'],
            ['goal', "SELECT name FROM goals WHERE household_id = ? AND currency = ? AND status IN ('requested', 'active', 'reached') ORDER BY name"],
        ];
        foreach ($queries as [$what, $sql]) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$householdId, $key]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $label) {
                $using[] = "the $what \"$label\"";
            }
        }
        if ($using) {
            $shown = array_slice($using, 0, 5);
            $more = count($using) > 5 ? ' and ' . (count($using) - 5) . ' more' : '';
            throw new ApiException(409, "\"{$unit['name']}\" can't be removed while it is used by " . implode(', ', $shown) . "$more. Remove or change those first.");
        }
        $now = $this->clock->nowSql();
        $this->pdo->prepare('UPDATE custom_units SET active = 0, removed_at = ? WHERE id = ?')->execute([$now, $unitId]);
        // A removed unit's bucket percentages go away so nothing keeps splitting into it (its balances stay).
        $this->pdo->prepare('DELETE FROM bucket_settings WHERE currency = ?')->execute([$key]);
    }

    // ---- helpers ---------------------------------------------------------------------------------------

    private function mine(int $householdId, int $unitId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM custom_units WHERE id = ? AND household_id = ?');
        $stmt->execute([$unitId, $householdId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new ApiException(404, 'Unit not found.');
        }
        return $row;
    }

    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw new ApiException(422, 'Give the unit a name (up to ' . self::MAX_NAME . ' characters).');
        }
        if (in_array(mb_strtolower($name), ['points', 'point', 'money'], true)) {
            throw new ApiException(422, '"Points" and "Money" are already there. Pick a different name.');
        }
        return $name;
    }

    private function assertNameFree(int $householdId, string $name, ?int $exceptId, array $active): void
    {
        foreach ($active as $u) {
            if ($u['id'] !== $exceptId && mb_strtolower($u['name']) === mb_strtolower($name)) {
                throw new ApiException(422, "You already have a unit called \"{$u['name']}\".");
            }
        }
    }
}
