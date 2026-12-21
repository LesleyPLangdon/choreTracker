<?php
declare(strict_types=1);

namespace App;

use App\Money\Currency;
use PDO;

/**
 * The ledger is APPEND-ONLY: this class can add entries and read balances, and nothing else.
 * There is no update or delete. A mistake is fixed by appending an offsetting entry.
 * Balances are always computed from the entries, never stored.
 */
final class Ledger
{
    public const BUCKETS = ['pending', 'spending', 'savings', 'giving', 'goal'];
    public const TYPES = ['earning', 'unlock', 'bucket_split', 'forfeit', 'goal_transfer',
        'reward_redemption', 'payout_transfer', 'parent_adjustment'];

    public function __construct(private PDO $pdo, private Clock $clock) {}

    /**
     * @param array{chore_instance_id?:int, goal_id?:int, reward_request_id?:int, local_date?:string,
     *              created_by_type?:string, created_by_id?:int, note?:string, batch?:string, action?:string} $ref
     */
    public function append(int $householdId, int $kidId, string $currency, string $bucket, string $type, int $amount, array $ref = []): int
    {
        if (!Currency::wellFormed($currency) || !in_array($bucket, self::BUCKETS, true) || !in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Invalid ledger currency, bucket, or entry type.');
        }
        // A custom unit must belong to this household (it may be a removed unit: leftover balances can still be paid out).
        $unitId = Currency::unitId($currency);
        if ($unitId !== null) {
            $owns = $this->pdo->prepare('SELECT 1 FROM custom_units WHERE id = ? AND household_id = ?');
            $owns->execute([$unitId, $householdId]);
            if (!$owns->fetchColumn()) {
                throw new \InvalidArgumentException('That unit does not belong to this household.');
            }
        }
        $this->pdo->prepare(
            'INSERT INTO ledger_entries (household_id, kid_id, currency, bucket, entry_type, amount, local_date,
               chore_instance_id, goal_id, reward_request_id, created_by_type, created_by_id, note, batch_id, action, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $householdId, $kidId, $currency, $bucket, $type, $amount, $ref['local_date'] ?? null,
            $ref['chore_instance_id'] ?? null, $ref['goal_id'] ?? null, $ref['reward_request_id'] ?? null,
            $ref['created_by_type'] ?? 'system', $ref['created_by_id'] ?? null, $ref['note'] ?? null,
            $ref['batch'] ?? null, $ref['action'] ?? null,
            $this->clock->nowSql(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** A fresh id to tag the entries of one move together (used to word the activity list). */
    public function newBatch(): string
    {
        return bin2hex(random_bytes(8));
    }

    /** What a goal currently holds (computed from the ledger, like every balance). */
    public function goalBalance(int $goalId): int
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM ledger_entries WHERE goal_id = ? AND bucket = 'goal'");
        $stmt->execute([$goalId]);
        return (int) $stmt->fetchColumn();
    }

    /** Balance of one bucket in one currency (whole points, or cents). */
    public function balance(int $kidId, string $currency, string $bucket): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM ledger_entries WHERE kid_id = ? AND currency = ? AND bucket = ?');
        $stmt->execute([$kidId, $currency, $bucket]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string,int> bucket => balance for one currency */
    public function balances(int $kidId, string $currency): array
    {
        $out = array_fill_keys(self::BUCKETS, 0);
        $stmt = $this->pdo->prepare('SELECT bucket, SUM(amount) AS total FROM ledger_entries WHERE kid_id = ? AND currency = ? GROUP BY bucket');
        $stmt->execute([$kidId, $currency]);
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['bucket']] = (int) $row['total'];
        }
        return $out;
    }
}
