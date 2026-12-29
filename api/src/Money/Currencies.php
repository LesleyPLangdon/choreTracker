<?php
declare(strict_types=1);

namespace App\Money;

use PDO;

/**
 * Which currencies a kid "uses". There is no per-kid currency setting: a currency appears on a kid's screens only if
 * the kid has a chore, any ledger activity, a goal, or a Savings/Giving setting in it. A points-only kid never sees money.
 */
final class Currencies
{
    public function __construct(private PDO $pdo, private Units $units) {}

    /** @return list<string> in display order: points, money, then custom units in the order they were created */
    public function inUse(int $kidId): array
    {
        $household = $this->pdo->prepare('SELECT household_id FROM kids WHERE id = ?');
        $household->execute([$kidId]);
        $householdId = (int) $household->fetchColumn();
        $out = [];
        foreach ([Currency::POINTS, Currency::MONEY] as $currency) {
            if ($this->uses($kidId, $currency)) {
                $out[] = $currency;
            }
        }
        foreach ($this->units->list($householdId, true) as $unit) {
            // A removed unit only shows while the kid still has something in it (so a parent can pay it out).
            if ($unit['active'] ? $this->uses($kidId, $unit['key']) : $this->hasBalance($kidId, $unit['key'])) {
                $out[] = $unit['key'];
            }
        }
        return $out;
    }

    private function hasBalance(int $kidId, string $currency): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM ledger_entries WHERE kid_id = ? AND currency = ? GROUP BY bucket HAVING SUM(amount) <> 0 LIMIT 1');
        $stmt->execute([$kidId, $currency]);
        return (bool) $stmt->fetchColumn();
    }

    public function uses(int $kidId, string $currency): bool
    {
        $checks = [
            "SELECT 1 FROM chores WHERE kid_id = ? AND ? IN (currency, currency2) AND active = 1 LIMIT 1",
            "SELECT 1 FROM ledger_entries WHERE kid_id = ? AND currency = ? LIMIT 1",
            "SELECT 1 FROM goals WHERE kid_id = ? AND currency = ? AND status IN ('requested', 'active', 'reached', 'used') LIMIT 1",
            "SELECT 1 FROM bucket_settings WHERE kid_id = ? AND currency = ? AND savings_pct + giving_pct > 0 LIMIT 1",
        ];
        foreach ($checks as $sql) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$kidId, $currency]);
            if ($stmt->fetchColumn()) {
                return true;
            }
        }
        return false;
    }

    /** Keep only the in-use currencies of a currency => amount map. */
    public function only(int $kidId, array $byCurrency): array
    {
        return array_intersect_key($byCurrency, array_flip($this->inUse($kidId)));
    }
}
