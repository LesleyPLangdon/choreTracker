<?php
declare(strict_types=1);

namespace App\Money;

/** What each household plan allows. Only the free plan is limited so far. */
final class Plans
{
    /** Build-an-avatar. Every plan has it for now; this is the one place it would become a paid feature. */
    public static function allowsAvatar(string $plan): bool
    {
        return true;
    }

    /** How many goals a kid can have at once (requested, active, or reached but not yet used). */
    public static function maxActiveGoals(string $plan): int
    {
        return $plan === 'free' ? 1 : 25;
    }

    /**
     * How many custom units (beyond points and money) a household can have at once. Removed units don't count.
     * Free = 1 is a placeholder until free vs. paid is decided.
     */
    public static function maxCustomUnits(string $plan): int
    {
        return $plan === 'free' ? 1 : 10;
    }
}
