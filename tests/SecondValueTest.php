<?php
declare(strict_types=1);

namespace Tests;

/** A chore that gives two values, e.g. a little money and some Robux. */
final class SecondValueTest extends RulesTestCase
{
    private function unit(): string
    {
        $this->call('POST', '/units', ['name' => 'Robux'], $this->parent);
        return 'unit:' . $this->countRows('SELECT id FROM custom_units');
    }

    private function total(string $currency, string $bucket): int
    {
        return $this->countRows("SELECT COALESCE(SUM(amount), 0) FROM ledger_entries WHERE currency = '$currency' AND bucket = '$bucket'");
    }

    private function dog(string $unit, array $over = []): array
    {
        return $over + ['title' => 'Dog', 'value' => 50, 'currency' => 'money', 'value2' => 5, 'currency2' => $unit];
    }

    public function testBothAreEarnedOnceAndUndoneTogether(): void
    {
        $unit = $this->unit();
        $this->chore($this->dog($unit));
        $row = $this->row('Dog');
        $this->assertSame([50, 'money', 5, $unit], [$row['value'], $row['currency'], $row['value2'], $row['currency2']]);
        $this->done($row['id']);
        $this->approve($row['id']);
        $this->approve($row['id']);
        $this->assertSame([50, 5], [$this->total('money', 'spending'), $this->total($unit, 'spending')]);

        $this->assertSame(200, $this->call('POST', "/instances/{$row['id']}/undo-approval", [], $this->parent)[0]);
        $this->assertSame([0, 0], [$this->total('money', 'spending'), $this->total($unit, 'spending')]);
        $this->approve($row['id']);
        $this->assertSame([50, 5], [$this->total('money', 'spending'), $this->total($unit, 'spending')]);
    }

    public function testBothStayLockedAndForfeitTogether(): void
    {
        $unit = $this->unit();
        $this->chore(['title' => 'Must', 'required' => true]);
        $this->chore($this->dog($unit, ['auto_approve' => true]));
        $this->clock->set('2026-12-01 15:00:00');
        $this->done($this->row('Dog')['id']);
        $this->assertSame([50, 5], [$this->total('money', 'pending'), $this->total($unit, 'pending')]);
        $this->clock->set('2026-12-02 15:00:00');
        $this->kidList($this->kid);
        $this->assertSame([0, 0], [$this->total('money', 'pending'), $this->total($unit, 'pending')]);
        $this->assertSame([0, 0], [$this->total('money', 'spending'), $this->total($unit, 'spending')]);
    }

    public function testRulesForTheSecondValue(): void
    {
        $unit = $this->unit();
        $post = fn (array $f) => $this->call('POST', '/chores', $f + ['title' => 'X', 'schedule_type' => 'daily', 'kid_ids' => [$this->kidId]], $this->parent)[0];
        $this->assertSame(422, $post(['value2' => 5, 'currency2' => $unit]), 'needs a first value');
        $this->assertSame(422, $post(['value' => 1, 'currency' => 'money', 'value2' => 5, 'currency2' => 'money']), 'must differ');
        $this->assertSame(422, $post(['value' => 1, 'currency' => 'money', 'value2' => 5, 'currency2' => 'unit:999']));

        $id = $this->chore($this->dog($unit));
        $unitId = substr($unit, 5);
        $this->assertSame(409, $this->call('DELETE', "/units/$unitId", [], $this->parent)[0], 'a unit used as a second value is in use');
        $slot = ['id' => $this->countRows('SELECT id FROM chore_slots'), 'label' => 'Anytime'];
        $this->row('Dog');
        $edit = ['title' => 'Dog', 'value' => 50, 'currency' => 'money', 'schedule_type' => 'daily', 'slots' => [$slot], 'apply_to' => 'all'];
        $this->assertSame(200, $this->call('PUT', "/chores/$id", $edit, $this->parent)[0]);
        $this->assertNull($this->row('Dog')['value2'], 'removing it updates an untouched to-do');
    }

    public function testPointsAsTheSecondValueAreTheDefaultGamePoints(): void
    {
        $this->chore(['title' => 'Dog', 'value' => 50, 'currency' => 'money', 'value2' => 8, 'currency2' => 'points', 'auto_approve' => true]);
        $this->done($this->row('Dog')['id']);
        $this->assertSame(8, $this->countRows('SELECT COALESCE(SUM(amount), 0) FROM game_point_entries'));
    }
}
