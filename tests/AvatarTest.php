<?php
declare(strict_types=1);

namespace Tests;

use App\Seeder;

/** Phase 6 part 1: the switch, game points, unlocks and rank, the shop, and the saved avatar. */
final class AvatarTest extends RulesTestCase
{
    // ---- helpers ---------------------------------------------------------------------------------------

    private function state(?string $kid = null): array
    {
        [$status, $body] = $this->call('GET', '/kid/avatar', [], $kid ?? $this->kid);
        $this->assertSame(200, $status, json_encode($body));
        return $body;
    }

    private function balance(): int
    {
        return $this->countRows('SELECT COALESCE(SUM(amount), 0) FROM game_point_entries');
    }

    private function days(): int
    {
        return $this->state()['days'];
    }

    private function parentCall(string $path, array $body): array
    {
        return $this->call('POST', "/kids/{$this->kidId}/avatar/$path", $body, $this->parent);
    }

    private function givePoints(int $amount): void
    {
        $this->assertSame(200, $this->parentCall('points', ['amount' => $amount, 'note' => 'test'])[0]);
    }

    private function giveDays(int $days): void
    {
        $r = $this->parentCall('days', ['days' => $days, 'note' => 'test']);
        $this->assertSame(200, $r[0], json_encode($r[1]));
    }

    private function buy(string $item, ?string $kid = null): array
    {
        return $this->call('POST', '/kid/avatar/buy', ['item' => $item], $kid ?? $this->kid);
    }

    private function look(array $wear = [], array $over = []): array
    {
        return $over + [
            'body' => 0, 'skin' => 'medium', 'fantasy' => null, 'face' => 'face-1', 'eye' => 0, 'hair' => 'bun', 'hairColor' => 1,
            'wear' => $wear + ['top' => 'top-tee', 'jacket' => null, 'bottoms' => 'bottoms-jeans', 'dress' => null, 'shoes' => 'shoes-sneakers',
                'hat' => null, 'held' => null, 'earrings' => null, 'necklace' => null, 'bracelet' => null, 'glasses' => null],
            'colors' => [],
        ];
    }

    private function save(array $look): array
    {
        return $this->call('PUT', '/kid/avatar/look', ['look' => $look], $this->kid);
    }

    private function setOn(bool $on): void
    {
        $this->assertSame(200, $this->call('PUT', "/kids/{$this->kidId}", ['avatar_enabled' => $on], $this->parent)[0]);
    }

    private function at(string $day): void
    {
        $this->clock->set("$day 15:00:00");
    }

    private function undoApproval(int $instanceId): void
    {
        $r = $this->call('POST', "/instances/$instanceId/undo-approval", [], $this->parent);
        $this->assertSame(200, $r[0], json_encode($r[1]));
    }

    // ---- the switch -------------------------------------------------------------------------------------

    public function testExistingKidsStartOffAndNewKidsStartOn(): void
    {
        $default = $this->pdo->query("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kids' AND COLUMN_NAME = 'avatar_enabled'")->fetchColumn();
        $this->assertSame('0', trim((string) $default, "'"), 'a kid already in the database gets the column default: off');
        $this->assertSame(1, $this->countRows("SELECT avatar_enabled FROM kids WHERE id = {$this->kidId}"));
        $this->call('POST', '/kids', ['nickname' => 'Sam', 'avatar' => '🐼', 'pin' => '1234', 'avatar_enabled' => false], $this->parent);
        $this->assertSame(0, $this->countRows("SELECT avatar_enabled FROM kids WHERE nickname = 'Sam'"));
    }

    public function testOffHidesEverythingAndOnAgainRestoresIt(): void
    {
        $this->chore(['title' => 'Fish', 'value' => 10, 'currency' => 'points', 'auto_approve' => true]);
        $this->done($this->row('Fish')['id']);
        $this->assertSame(10, $this->balance());

        $this->setOn(false);
        $this->assertSame(['on' => false], $this->kidList($this->kid)['crew']);
        $this->assertSame(403, $this->call('GET', '/kid/avatar', [], $this->kid)[0]);
        $this->assertSame(403, $this->buy('top-hoodie')[0]);
        $this->assertSame(403, $this->save($this->look())[0]);
        $this->assertSame(403, $this->parentCall('points', ['amount' => 5, 'note' => 'x'])[0]);
        // Approvals while off earn nothing, but the day still counts.
        $this->at('2026-12-01');
        $this->done($this->row('Fish')['id']);
        $this->assertSame(10, $this->balance());

        $this->setOn(true);
        $this->assertSame(10, $this->state()['balance']);
        $this->assertSame(2, $this->days());
    }

    public function testOnlyApprovalsAfterFirstTurningOnCount(): void
    {
        $this->setOn(false);
        $this->pdo->exec('UPDATE kids SET avatar_enabled_at = NULL'); // as for a kid who existed before this phase
        $this->chore(['title' => 'Fish', 'value' => 10, 'currency' => 'points', 'auto_approve' => true]);
        $this->chore(['title' => 'Bed', 'value' => 7, 'currency' => 'points']);
        $this->done($this->row('Fish')['id']);
        $bed = $this->row('Bed')['id'];
        $this->done($bed);

        $this->setOn(true);
        $s = $this->state();
        $this->assertSame([0, 0, false], [$s['balance'], $s['days'], $s['unlocked']]);
        $this->approve($bed); // reported before, approved after: counts
        $s = $this->state();
        $this->assertSame([7, 1, true], [$s['balance'], $s['days'], $s['unlocked']]);
    }

    // ---- game points ----------------------------------------------------------------------------------

    public function testEveryApprovalRouteEarnsOnce(): void
    {
        $this->chore(['title' => 'Parent', 'value' => 1, 'currency' => 'points']);
        $this->chore(['title' => 'Mark', 'value' => 2, 'currency' => 'points']);
        $this->chore(['title' => 'Auto', 'value' => 4, 'currency' => 'points', 'auto_approve' => true]);
        $this->chore(['title' => 'Fill', 'value' => 8, 'currency' => 'points']);

        $id = $this->row('Parent')['id'];
        $this->done($id);
        $this->approve($id);
        $this->approve($id); // double tap
        $mark = $this->row('Mark')['id'];
        $this->call('POST', "/instances/$mark/mark-done", [], $this->parent);
        $this->call('POST', "/instances/$mark/mark-done", [], $this->parent);
        $this->done($this->row('Auto')['id']);
        $slot = $this->row('Fill')['slot_id'];
        $this->at('2026-12-01');
        $r = $this->call('POST', "/kids/{$this->kidId}/back-fill", ['slot_id' => $slot, 'date' => '2026-11-30'], $this->parent);
        $this->assertSame(200, $r[0], json_encode($r[1]));

        $this->assertSame(15, $this->balance());
        $this->assertSame(4, $this->countRows('SELECT COUNT(*) FROM game_point_entries'));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM ledger_entries WHERE amount = 0'));
    }

    public function testDefaultsFollowTheChoresPointsUntilAParentTypesANumber(): void
    {
        $id = $this->chore(['title' => 'Bed', 'value' => 5, 'currency' => 'points', 'game_points' => 5]);
        $this->assertSame(1, $this->countRows('SELECT game_points IS NULL FROM chores'), 'typing the same number means "follow"');
        $slot = ['id' => $this->countRows('SELECT id FROM chore_slots'), 'label' => 'Anytime'];
        $edit = fn (array $f) => $this->assertSame(200, $this->call('PUT', "/chores/$id", $f + ['title' => 'Bed', 'currency' => 'points', 'schedule_type' => 'daily', 'slots' => [$slot], 'apply_to' => 'all'], $this->parent)[0]);
        $snapshot = fn () => $this->countRows('SELECT game_points FROM chore_instances');
        $this->row('Bed');
        $this->assertSame(5, $snapshot());
        $edit(['value' => 9]);
        $this->assertSame(9, $snapshot());
        $edit(['value' => 9, 'game_points' => 1]);
        $this->assertSame(1, $snapshot());
        $edit(['value' => 20]); // the field wasn't sent: the typed number stays
        $this->assertSame(1, $snapshot());
        $edit(['value' => 20, 'game_points' => 0]);
        $this->assertSame(0, $snapshot());
        $this->done($this->row('Bed')['id']);
        $this->approve($this->row('Bed')['id']);
        $this->assertSame(0, $this->balance());
    }

    public function testMoneyUnitAndNoValueChores(): void
    {
        $this->call('POST', '/units', ['name' => 'minutes'], $this->parent);
        $unit = 'unit:' . $this->countRows('SELECT id FROM custom_units');
        foreach ([
            ['title' => 'Dog', 'value' => 100, 'currency' => 'money', 'game_points' => 10],
            ['title' => 'Read', 'value' => 20, 'currency' => $unit, 'game_points' => 3],
            ['title' => 'Teeth', 'game_points' => 2],
            ['title' => 'Blank', 'value' => 100, 'currency' => 'money'],
            ['title' => 'Nothing'],
        ] as $chore) {
            $this->chore($chore + ['auto_approve' => true]);
        }
        foreach (['Dog', 'Read', 'Teeth', 'Blank', 'Nothing'] as $title) {
            $this->done($this->row($title)['id']);
        }
        $this->assertSame(15, $this->balance());
        $this->assertSame(3, $this->countRows('SELECT COUNT(*) FROM ledger_entries WHERE entry_type = \'earning\''), 'no game point reaches the ledger');
    }

    public function testUndoTakesPointsBackEvenBelowZeroAndApprovingAgainEarnsAgain(): void
    {
        $this->chore(['title' => 'Bed', 'value' => 30, 'currency' => 'points']);
        $id = $this->row('Bed')['id'];
        $this->done($id);
        $this->approve($id);
        $this->giveDays(1);
        $this->givePoints(10);
        $this->assertSame(200, $this->buy('top-hoodie')[0]); // 40 of 40
        $this->undoApproval($id);
        $this->assertSame(-30, $this->balance());
        $this->assertSame(409, $this->buy('bottoms-leggings')[0]);
        $this->approve($id);
        $this->assertSame(0, $this->balance());
    }

    public function testAForfeitedDayKeepsGamePointsButDoesNotCount(): void
    {
        $this->chore(['title' => 'Must', 'required' => true]);
        $this->chore(['title' => 'Fish', 'value' => 10, 'currency' => 'points', 'auto_approve' => true]);
        $this->at('2026-12-01');
        $this->done($this->row('Fish')['id']);
        $this->assertSame(0, $this->days(), 'still locked');
        $this->assertTrue($this->state()['unlocked'], 'the first approval opens the avatar before the day unlocks');
        $this->at('2026-12-02');
        $this->assertSame(0, $this->days());
        $this->assertSame('forfeited', $this->dayStatus('2026-12-01'));
        $this->assertSame(10, $this->balance());
    }

    // ---- rank days and milestones ------------------------------------------------------------------------

    public function testDaysThreeFiveSevenAndTwentyOne(): void
    {
        $this->chore(['title' => 'A', 'auto_approve' => true]);
        $this->chore(['title' => 'B', 'auto_approve' => true]);
        $seen = [];
        $expected = [1 => 'avatar', 3 => 'gift:palm-up-squishy', 5 => 'gift:hat-beanie', 7 => 'rank:1', 21 => 'rank:2'];
        for ($n = 1; $n <= 21; $n++) {
            $this->at(date('Y-m-d', strtotime("2026-11-30 +$n days")));
            $this->done($this->row('A')['id']);
            $this->done($this->row('B')['id']);
            $this->assertSame($n, $this->days(), 'two chores on one day count once');
            $news = $this->state()['news'];
            $this->assertSame($expected[$n] ?? null, $news['key'] ?? null, "day $n");
            if ($news) {
                $this->call('POST', '/kid/avatar/seen', ['milestone' => $news['key']], $this->kid);
                $this->assertNull($this->state()['news'], 'each message shows once');
                $seen[] = $news['key'];
            }
        }
        $this->assertSame(array_values($expected), $seen);
        $this->assertSame(2, $this->state()['rank']);
    }

    public function testEmptyDaysDoNotCountAndBackFillAndUnlockDo(): void
    {
        $this->chore(['title' => 'Must', 'required' => true]);
        $this->chore(['title' => 'Fish', 'auto_approve' => true]);
        $this->chore(['title' => 'Later']);
        $this->at('2026-12-01');
        $slot = $this->row('Must')['slot_id'];
        $this->done($this->row('Fish')['id']); // day 1: Must is never done, so it forfeits
        $this->at('2026-12-02'); // day 2: nothing approved
        $this->at('2026-12-03');
        $this->assertSame(0, $this->days());
        $this->call('POST', "/kids/{$this->kidId}/back-fill", ['slot_id' => $slot, 'date' => '2026-12-01'], $this->parent);
        $this->assertSame(1, $this->days(), 'back-fill unlocks the past day');
        $this->done($this->row('Fish')['id']);
        $this->at('2026-12-04');
        $this->assertSame(1, $this->days());
        $this->call('POST', "/kids/{$this->kidId}/days/2026-12-03/unlock", [], $this->parent);
        $this->assertSame(2, $this->days(), 'a parent override unlocks it');
        $this->call('POST', "/kids/{$this->kidId}/days/2026-12-03/forfeit", [], $this->parent);
        $this->assertSame(1, $this->days());
    }

    public function testNothingIsTakenAwayAfterAnUndo(): void
    {
        $this->chore(['title' => 'Bed']);
        $this->giveDays(6);
        $id = $this->row('Bed')['id'];
        $this->done($id);
        $this->approve($id);
        $this->assertSame(1, $this->state()['rank']);
        $this->undoApproval($id);
        $s = $this->state();
        $this->assertSame([6, 1, true], [$s['days'], $s['rank'], $s['unlocked']]);
        $this->assertContains('palm-up-squishy', $s['owned']);
        $this->assertContains('hat-beanie', $s['owned']);
    }

    public function testParentAdjustmentsCanLowerARankButKeepGiftsAndPurchases(): void
    {
        $this->giveDays(21);
        $this->givePoints(100);
        $this->assertSame(200, $this->buy('earrings-studs')[0]);
        $this->giveDays(-16); // 5 days
        $s = $this->state();
        $this->assertSame([5, 0], [$s['days'], $s['rank']]);
        foreach (['earrings-studs', 'hat-beanie', 'palm-up-squishy'] as $item) {
            $this->assertContains($item, $s['owned']);
        }
        $this->assertSame(403, $this->buy('earrings-hoops')[0], 'buying higher-rank items locks again');
        $this->assertSame(200, $this->save($this->look(['earrings' => 'earrings-studs']))[0]);
        $this->assertSame(422, $this->parentCall('days', ['days' => -6, 'note' => 'x'])[0], 'not below zero');
        $this->assertSame(422, $this->parentCall('days', ['days' => 1, 'note' => ''])[0], 'a note is required');
        $this->giveDays(2);
        $this->assertSame(1, $this->state()['rank'], 'earned back');
    }

    public function testStarsAfterFirstMate(): void
    {
        $this->giveDays(180);
        $s = $this->state();
        $this->assertSame([5, 2], [$s['rank'], $s['stars']]);
    }

    // ---- the shop --------------------------------------------------------------------------------------

    public function testBuyingChecksEverythingOnTheServer(): void
    {
        $this->assertSame(403, $this->buy('top-hoodie')[0], 'not open before the first approved chore');
        $this->giveDays(1);
        $this->assertSame(409, $this->buy('top-hoodie')[0], 'not enough points');
        $this->givePoints(500);
        $this->assertSame(200, $this->call('POST', '/kid/avatar/buy', ['item' => 'top-hoodie', 'price' => 0], $this->kid)[0]);
        $this->assertSame(460, $this->balance(), 'price from the catalog, never the request');
        $this->assertSame(409, $this->buy('top-hoodie')[0], 'already owned');
        $this->assertSame(422, $this->buy('top-tee')[0], 'free items are never sold');
        $this->assertSame(422, $this->buy('hat-beanie')[0], 'gifts are never sold');
        $this->assertSame(422, $this->buy('no-such-thing')[0]);
        $this->assertSame(403, $this->buy('earrings-studs')[0], 'locked by rank');
        $this->assertSame(403, $this->buy('fantasy')[0]);
        $this->giveDays(6);
        $this->assertSame(200, $this->buy('earrings-studs')[0]);
        $this->assertSame(422, $this->save($this->look([], ['fantasy' => 2]))[0], 'fantasy skin not bought yet');
        $this->assertSame(200, $this->buy('fantasy')[0]);
        $this->assertSame(320, $this->balance());
        $this->assertSame(200, $this->save($this->look([], ['fantasy' => 2]))[0]);
        $this->assertSame(200, $this->save($this->look())[0], 'switching back is free');
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM kid_purchases WHERE item_key = 'top-hoodie'"));
    }

    public function testRefundGivesThePointsBackAndTakesTheItemOff(): void
    {
        $this->giveDays(7);
        $this->givePoints(300);
        foreach (['top-hoodie', 'shoes-boots', 'earrings-studs', 'fantasy'] as $item) {
            $this->assertSame(200, $this->buy($item)[0], $item);
        }
        $this->assertSame(200, $this->save($this->look(['top' => 'top-hoodie', 'shoes' => 'shoes-boots', 'earrings' => 'earrings-studs'], ['fantasy' => 0]))[0]);
        $ids = $this->pdo->query('SELECT item_key, id FROM kid_purchases')->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach ($ids as $id) {
            $this->assertSame(200, $this->parentCall("purchases/$id/refund", [])[0]);
        }
        $this->assertSame(404, $this->parentCall("purchases/{$ids['top-hoodie']}/refund", [])[0], 'only once');
        $this->assertSame(300, $this->balance());
        $look = $this->state()['look'];
        $this->assertSame(['top-tee', 'shoes-sneakers', null, null], [$look['wear']['top'], $look['wear']['shoes'], $look['wear']['earrings'], $look['fantasy']]);
        $this->assertSame(200, $this->buy('top-hoodie')[0], 'can buy it again');
    }

    public function testAnotherHouseholdAndKidsAreKeptOut(): void
    {
        [$other] = $this->registerParent('other@example.com');
        foreach (['points' => ['amount' => 5, 'note' => 'x'], 'days' => ['days' => 1, 'note' => 'x'], 'purchases/1/refund' => []] as $path => $body) {
            $this->assertSame(404, $this->call('POST', "/kids/{$this->kidId}/avatar/$path", $body, $other)[0]);
            $this->assertContains($this->call('POST', "/kids/{$this->kidId}/avatar/$path", $body, $this->kid)[0], [401, 403], "a kid can't call $path");
        }
        $this->assertSame(404, $this->call('GET', "/kids/{$this->kidId}/avatar", [], $other)[0]);
        $this->assertContains($this->call('GET', "/kids/{$this->kidId}/avatar", [], $this->kid)[0], [401, 403]);
    }

    // ---- the saved avatar -----------------------------------------------------------------------------------

    public function testCannotSaveUnownedLockedOrUnknownThings(): void
    {
        $this->giveDays(5);
        foreach ([['top' => 'top-hoodie'], ['earrings' => 'earrings-studs'], ['top' => 'nope'], ['top' => 'hat-beanie'], ['shoes' => null]] as $wear) {
            $this->assertSame(422, $this->save($this->look($wear))[0], json_encode($wear));
        }
        foreach ([['skin' => 'blue'], ['body' => 3], ['eye' => -1], ['hair' => 'x'], ['face' => 'face-9']] as $over) {
            $this->assertSame(422, $this->save($this->look([], $over))[0], json_encode($over));
        }
        $this->assertSame(422, $this->save($this->look([], ['colors' => ['top-tee' => ['main' => 99]]]))[0]);
    }

    public function testGiftsCanBeWornColoredAndRemovedWhileTheirCategoryIsLocked(): void
    {
        $this->giveDays(3); // held items open at day 7; the squishy arrives at day 3
        $r = $this->save($this->look(['held' => 'palm-up-squishy'], ['colors' => ['palm-up-squishy' => ['main' => 4], 'top-hoodie' => ['main' => 1]]]));
        $this->assertSame(200, $r[0], json_encode($r[1]));
        $this->assertSame(['palm-up-squishy' => ['main' => 4]], $r[1]['look']['colors'], 'colors of unowned items are not kept');
        $this->assertSame(200, $this->save($this->look())[0]);
        $this->assertNull($this->state()['look']['wear']['held']);
    }

    // ---- demo data ---------------------------------------------------------------------------------------

    public function testSeedSetsUpTheThreeAvatarKids(): void
    {
        $seeder = new Seeder($this->pdo, test_config(), $this->clock);
        $seeder->reset();
        $links = $seeder->seed()['kid_links'];
        $alex = $this->state($this->kidToken($links['Alex']));
        $this->assertSame([8, 1, 140], [$alex['days'], $alex['rank'], $alex['balance']]);
        $this->assertNotNull($alex['look']);
        $this->assertNull($alex['news']);
        $this->assertSame(403, $this->call('GET', '/kid/avatar', [], $this->kidToken($links['Sam']))[0]);
        $riley = $this->state($this->kidToken($links['Riley']));
        $this->assertSame([false, 0, null], [$riley['unlocked'], $riley['balance'], $riley['look']]);
    }
}
