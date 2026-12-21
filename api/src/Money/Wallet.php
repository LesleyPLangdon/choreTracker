<?php
declare(strict_types=1);

namespace App\Money;

use App\Clock;
use App\Http\ApiException;
use App\Ledger;
use PDO;

/**
 * Parent money actions on a kid's buckets: pay out of Spending (money only), mark Savings transferred, mark Giving
 * given, and adjust any bucket. Nothing here ever takes a bucket below zero. Every change is an appended ledger entry.
 */
final class Wallet
{
    public function __construct(private PDO $pdo, private Clock $clock, private Ledger $ledger, private Units $units) {}

    /**
     * Points, money, and every custom unit the household has (removed ones too, so leftovers can be seen and paid out).
     * @return array<string,array<string,int>> bucket => currency => balance
     */
    public function balances(int $kidId): array
    {
        $household = $this->pdo->prepare('SELECT household_id FROM kids WHERE id = ?');
        $household->execute([$kidId]);
        $keys = array_merge([Currency::POINTS, Currency::MONEY], array_column($this->units->list((int) $household->fetchColumn(), true), 'key'));
        $out = [];
        foreach (['spending', 'savings', 'giving'] as $bucket) {
            foreach ($keys as $currency) {
                $out[$bucket][$currency] = $this->ledger->balance($kidId, $currency, $bucket);
            }
        }
        return $out;
    }

    /**
     * "I gave her $5", "she used 30 minutes": money and custom units, out of Spending, never more than the balance.
     * Points never have payouts (they leave through rewards, goals, or adjustments). A removed unit can still be paid out.
     */
    public function payOut(int $householdId, int $parentId, int $kidId, string $currency, int $amount, ?string $note): array
    {
        if (Currency::isPoints($currency)) {
            throw new ApiException(422, "Points can't be paid out. Kids spend them on rewards and goals.");
        }
        return $this->move($householdId, $parentId, $kidId, $currency, 'spending', $amount, 'payout', $note, 'payout');
    }

    /** The parent moved Savings into a real savings account. */
    public function markTransferred(int $householdId, int $parentId, int $kidId, string $currency, int $amount, ?string $note): array
    {
        return $this->move($householdId, $parentId, $kidId, $currency, 'savings', $amount, 'savings_transfer', $note, 'savings');
    }

    /** The parent gave Giving money away. */
    public function markGiven(int $householdId, int $parentId, int $kidId, string $currency, int $amount, ?string $note): array
    {
        return $this->move($householdId, $parentId, $kidId, $currency, 'giving', $amount, 'giving_given', $note, 'giving');
    }

    /** Add (+) or subtract (−) from Spending, Savings, or Giving, with a note. Never below zero. */
    public function adjust(int $householdId, int $parentId, int $kidId, string $bucket, string $currency, int $amount, string $note): array
    {
        if (!in_array($bucket, ['spending', 'savings', 'giving'], true)) {
            throw new ApiException(422, 'Choose Spending, Savings, or Giving.');
        }
        $this->checkCurrency($currency, $householdId);
        if ($amount === 0 || abs($amount) > Currency::maxAmount($currency)) {
            throw new ApiException(422, 'Enter an amount to add or subtract.');
        }
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 200) {
            throw new ApiException(422, 'Add a short note explaining the change.');
        }
        return $this->locked($kidId, function () use ($householdId, $parentId, $kidId, $bucket, $currency, $amount, $note) {
            if ($this->ledger->balance($kidId, $currency, $bucket) + $amount < 0) {
                throw new ApiException(422, 'That would take ' . ucfirst($bucket) . ' below zero.');
            }
            $this->ledger->append($householdId, $kidId, $currency, $bucket, 'parent_adjustment', $amount, [
                'note' => $note, 'created_by_type' => 'parent', 'created_by_id' => $parentId,
                'batch' => $this->ledger->newBatch(), 'action' => 'adjust',
            ]);
            return $this->balances($kidId);
        });
    }

    private function move(int $householdId, int $parentId, int $kidId, string $currency, string $bucket, int $amount, string $action, ?string $note, string $label): array
    {
        $this->checkCurrency($currency, $householdId);
        if ($amount < 1 || $amount > Currency::maxAmount($currency)) {
            throw new ApiException(422, 'Enter an amount greater than zero.');
        }
        $note = $note !== null ? trim($note) : null;
        if ($note !== null && mb_strlen($note) > 200) {
            throw new ApiException(422, 'Keep the note under 200 characters.');
        }
        return $this->locked($kidId, function () use ($householdId, $parentId, $kidId, $currency, $bucket, $amount, $action, $note, $label) {
            if ($this->ledger->balance($kidId, $currency, $bucket) < $amount) {
                throw new ApiException(422, "That's more than is in " . ucfirst($label) . '.');
            }
            $this->ledger->append($householdId, $kidId, $currency, $bucket, 'payout_transfer', -$amount, [
                'note' => $note !== '' ? $note : null, 'created_by_type' => 'parent', 'created_by_id' => $parentId,
                'batch' => $this->ledger->newBatch(), 'action' => $action,
            ]);
            return $this->balances($kidId);
        });
    }

    /** Any of the household's units, removed ones included (their leftover balances can still be paid out or adjusted). */
    private function checkCurrency(string $currency, int $householdId): void
    {
        $this->units->requireUsable($currency, $householdId, false);
    }

    private function locked(int $kidId, callable $fn): mixed
    {
        return Locks::kid($this->pdo, $kidId, $fn);
    }
}
