<?php
declare(strict_types=1);

namespace App\Chores;

use App\Http\ApiException;
use App\HouseholdTime;
use App\Money\Currency;
use App\Money\Units;
use App\Support\Validate;

/** Validates the chore form (create and edit) and turns it into clean values. */
final class ChoreInput
{
    public const MAX_SLOTS = 6;

    /**
     * @return array{title:string, value:?int, currency:?string, value2:?int, currency2:?string, schedule_type:string, days_of_week:int,
     *               due_date:?string, auto_approve:int, is_required:int, overdue_behavior:string,
     *               slots:list<array{id:?int,label:string,available_from:?string,due_by:?string}>}
     */
    public static function clean(array $in, HouseholdTime $time, Units $units, int $householdId): array
    {
        $title = Validate::name((string) ($in['title'] ?? ''), 'Chore name', 100);

        // Value: a whole number (points or a custom unit) or cents (money). No value = no currency. A chore may give a
        // second value in a different currency.
        [$value, $currency] = self::amount($in['value'] ?? null, $in['currency'] ?? null, $units, $householdId);
        [$value2, $currency2] = self::amount($in['value2'] ?? null, $in['currency2'] ?? null, $units, $householdId);
        if ($value2 !== null && $value === null) {
            throw new ApiException(422, 'Add the first value before a second one.');
        }
        if ($value2 !== null && $currency2 === $currency) {
            throw new ApiException(422, 'The two values must be different kinds (for example money and Robux).');
        }

        // Game points: blank = follow the default. A points chore's own number is stored as "follow", so it keeps up
        // when the points change. Left out of the request entirely, an edit keeps what the chore had.
        $gamePoints = $in['game_points'] ?? null;
        if ($gamePoints === '') {
            $gamePoints = null;
        }
        if ($gamePoints !== null && (!is_int($gamePoints) || $gamePoints < 0 || $gamePoints > 100000)) {
            throw new ApiException(422, 'Game points must be a whole number, 0 or more.');
        }
        if (($currency === Currency::POINTS && $gamePoints === $value) || ($currency2 === Currency::POINTS && $gamePoints === $value2)) {
            $gamePoints = null;
        }

        $type = $in['schedule_type'] ?? 'daily';
        if (!in_array($type, ['daily', 'one_off'], true)) {
            throw new ApiException(422, 'Choose "repeats" or "one time".');
        }

        $mask = 127;
        $dueDate = null;
        if ($type === 'daily') {
            $days = $in['days'] ?? [1, 2, 3, 4, 5, 6, 7];
            if (!is_array($days) || !$days) {
                throw new ApiException(422, 'Pick at least one day.');
            }
            $mask = 0;
            foreach ($days as $d) {
                if (!is_int($d) || $d < 1 || $d > 7) {
                    throw new ApiException(422, 'Days must be Monday to Sunday.');
                }
                $mask |= 1 << ($d - 1);
            }
        } elseif (($in['due_date'] ?? '') !== '' && ($in['due_date'] ?? null) !== null) {
            $dueDate = (string) $in['due_date'];
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
            if (!$parsed || $parsed->format('Y-m-d') !== $dueDate) {
                throw new ApiException(422, 'The due date must look like 2026-12-06.');
            }
        }

        $overdue = $in['overdue_behavior'] ?? ($type === 'daily' ? 'expire' : 'carry_over');
        if (!in_array($overdue, ['expire', 'carry_over'], true)) {
            throw new ApiException(422, 'Choose what happens if the chore is not done.');
        }

        return [
            'title' => $title,
            'value' => $value,
            'currency' => $currency,
            'value2' => $value2,
            'currency2' => $currency2,
            'game_points' => $gamePoints,
            'game_points_given' => array_key_exists('game_points', $in),
            'schedule_type' => $type,
            'days_of_week' => $mask,
            'due_date' => $dueDate,
            'auto_approve' => ($in['auto_approve'] ?? false) === true ? 1 : 0,
            'is_required' => ($in['required'] ?? false) === true ? 1 : 0,
            'overdue_behavior' => $overdue,
            'slots' => self::slots($in['slots'] ?? null, $time),
        ];
    }

    /** One value and what it is in, or [null, null] for none. */
    private static function amount(mixed $raw, mixed $currencyIn, Units $units, int $householdId): array
    {
        if ($raw === null || $raw === '' || $raw === 0) {
            return [null, null];
        }
        $currency = $units->requireUsable($currencyIn, $householdId, true, 'Choose what the value is in (points, money, or one of your units).');
        if (!is_int($raw) || $raw < 1) {
            throw new ApiException(422, 'The value must be a whole number greater than zero.');
        }
        if ($raw > Currency::maxChoreValue($currency)) {
            throw new ApiException(422, 'That value is too large.');
        }
        return [$raw, $currency];
    }

    /** @return list<array{id:?int,label:string,available_from:?string,due_by:?string}> */
    private static function slots(mixed $raw, HouseholdTime $time): array
    {
        if ($raw === null || $raw === []) {
            $raw = [[]]; // most chores have a single, unlabelled slot
        }
        if (!is_array($raw) || count($raw) > self::MAX_SLOTS) {
            throw new ApiException(422, 'A chore can have up to ' . self::MAX_SLOTS . ' times a day.');
        }
        $multiple = count($raw) > 1;
        $out = [];
        foreach (array_values($raw) as $slot) {
            if (!is_array($slot)) {
                throw new ApiException(422, 'Each time of day needs a label.');
            }
            $label = trim((string) ($slot['label'] ?? ''));
            if ($multiple && $label === '') {
                throw new ApiException(422, 'Give each time of day a label, like Morning or Evening.');
            }
            if (mb_strlen($label) > 40) {
                throw new ApiException(422, 'Labels can be up to 40 characters.');
            }
            $from = self::optionalTime($slot['available_from'] ?? null, 'Available from');
            $due = self::optionalTime($slot['due_by'] ?? null, 'Due by');
            if ($from !== null && $due !== null && $time->clockSecondsIntoDay($due) <= $time->clockSecondsIntoDay($from)) {
                throw new ApiException(422, 'The due-by time must be after the available-from time.');
            }
            $id = $slot['id'] ?? null;
            $out[] = [
                'id' => is_int($id) ? $id : null,
                'label' => $label !== '' ? $label : 'Anytime',
                'available_from' => $from,
                'due_by' => $due,
            ];
        }
        return $out;
    }

    private static function optionalTime(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return Validate::time((string) $value, $label);
    }
}
