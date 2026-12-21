<?php
declare(strict_types=1);

namespace App\Money;

/**
 * What a currency KEY means. A key is 'points', 'money', or 'unit:<id>' (a household's custom unit; see Money\Units).
 * This is the one place that knows how the kinds differ, so a new rule ("only points chores earn game points", say)
 * is one check here rather than a string comparison in twenty files. Pure functions: no database.
 *
 *  - points:      whole numbers, no payouts (points leave through rewards, goals, or parent adjustments)
 *  - money:       cents, payouts allowed
 *  - custom unit: whole numbers, payouts allowed (it is handed out and used outside the app, like money)
 */
final class Currency
{
    public const POINTS = 'points';
    public const MONEY = 'money';
    private const UNIT_PREFIX = 'unit:';

    public static function unitKey(int $unitId): string
    {
        return self::UNIT_PREFIX . $unitId;
    }

    /** Is this a key we could ever have issued? (Says nothing about whether a household owns that unit.) */
    public static function wellFormed(mixed $key): bool
    {
        return is_string($key) && ($key === self::POINTS || $key === self::MONEY || preg_match('/^unit:[1-9][0-9]{0,15}$/', $key) === 1);
    }

    public static function isPoints(string $key): bool
    {
        return $key === self::POINTS;
    }

    public static function isMoney(string $key): bool
    {
        return $key === self::MONEY;
    }

    public static function isCustom(string $key): bool
    {
        return str_starts_with($key, self::UNIT_PREFIX);
    }

    /** The custom_units id behind a 'unit:<id>' key, or null for points and money. */
    public static function unitId(string $key): ?int
    {
        return self::isCustom($key) ? (int) substr($key, strlen(self::UNIT_PREFIX)) : null;
    }

    /** Amounts are stored in cents (money) rather than whole numbers (points and custom units). */
    public static function usesCents(string $key): bool
    {
        return $key === self::MONEY;
    }

    /** Payouts ("I gave her $5", "she used 30 minutes") are for money and custom units, never points. */
    public static function allowsPayout(string $key): bool
    {
        return $key !== self::POINTS;
    }

    /** The biggest amount one parent action or reward price may use (whole units, or cents). */
    public static function maxAmount(string $key): int
    {
        return self::usesCents($key) ? 10000000 : 1000000;
    }

    /** The biggest value one chore may be worth. */
    public static function maxChoreValue(string $key): int
    {
        return self::usesCents($key) ? 1000000 : 100000; // $10,000, or 100,000 points/units
    }

    /** Sort position for display: points, money, then custom units in the order they were created. */
    public static function sortOrder(string $key): int
    {
        return match (true) {
            $key === self::POINTS => 0,
            $key === self::MONEY => 1,
            default => 1 + (self::unitId($key) ?? 0),
        };
    }

    /** SQL for ORDER BY: points, money, then custom units by id. $column is a trusted column name, never user input. */
    public static function orderSql(string $column): string
    {
        return "($column = 'points') DESC, ($column = 'money') DESC, CAST(SUBSTRING($column, 6) AS UNSIGNED)";
    }
}
