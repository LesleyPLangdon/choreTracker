<?php
declare(strict_types=1);

namespace Tests;

use App\Ledger;

/** Phase 4.5: custom units (e.g. "Robux", "minutes") that work like money, but in whole numbers and with their own name. */
final class UnitsTest extends MoneyTestCase
{
    private function plus(): void
    {
        $this->pdo->prepare("UPDATE households SET plan = 'plus' WHERE id = ?")->execute([$this->householdId]);
    }

    /** Add a unit as the parent and return its key (e.g. "unit:1"). */
    private function unit(string $name = 'Robux'): string
    {
        return $this->ok($this->parentCall('POST', '/units', ['name' => $name]), 201)['unit']['key'];
    }

    /** The household's units as the parent sees them: [key => [name, active]]. */
    private function units(): array
    {
        $out = [];
        foreach ($this->ok($this->parentCall('GET', '/units'))['units'] as $u) {
            $out[$u['key']] = [$u['name'], $u['active']];
        }
        return $out;
    }

    private function reward(string $name, int $cost, string $currency): array
    {
        return $this->ok($this->parentCall('POST', '/rewards', ['name' => $name, 'cost' => $cost, 'currency' => $currency]), 201)['reward'];
    }

    // ---- create / rename / remove, names, plan limit ------------------------------------------------------

    public function testCreateRenameAndRemoveAUnit(): void
    {
        $this->plus();
        $key = $this->unit('  Robux ');
        $this->assertSame([$key => ['Robux', true]], $this->units(), 'trimmed');
        $this->assertMatchesRegularExpression('/^unit:\d+$/', $key);

        $r = $this->ok($this->parentCall('PUT', '/units/' . substr($key, 5), ['name' => 'V-Bucks']));
        $this->assertSame($key, $r['unit']['key'], 'the key survives a rename');
        $this->assertSame([$key => ['V-Bucks', true]], $this->units());

        $this->ok($this->parentCall('DELETE', '/units/' . substr($key, 5)));
        $this->assertSame([$key => ['V-Bucks', false]], $this->units(), 'removed units are kept, not deleted, so history still has a name');
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM custom_units'));
    }

    public function testNameRules(): void
    {
        $this->plus();
        foreach (['', '   ', str_repeat('x', 31), 'Points', 'MONEY', 'point'] as $bad) {
            $this->ok($this->parentCall('POST', '/units', ['name' => $bad]), 422);
        }
        $this->unit(str_repeat('x', 30)); // exactly 30 is fine
        $this->unit('Robux');
        $this->ok($this->parentCall('POST', '/units', ['name' => 'robux']), 422); // unique, ignoring case
        $this->ok($this->parentCall('POST', '/units', ['name' => ' ROBUX ']), 422);
        $other = $this->unit('Minutes');
        $this->ok($this->parentCall('PUT', '/units/' . substr($other, 5), ['name' => 'robux']), 422, 'rename cannot collide either');
        $this->ok($this->parentCall('PUT', '/units/' . substr($other, 5), ['name' => 'MINUTES']), 200); // changing only the case of its own name is fine
        $this->ok($this->parentCall('PUT', '/units/' . substr($other, 5), ['name' => 'Points']), 422);
    }

    public function testPlanLimitFreeIsOneAndRemovedUnitsDoNotCount(): void
    {
        $first = $this->unit('Robux');
        [$status, $body] = $this->parentCall('POST', '/units', ['name' => 'Minutes']);
        $this->assertSame(403, $status);
        $this->assertStringContainsString('1 custom unit', $body['error']);

        $this->ok($this->parentCall('DELETE', '/units/' . substr($first, 5)));
        $this->unit('Minutes'); // the removed one no longer counts

        $this->plus();
        for ($n = 2; $n <= 10; $n++) {
            $this->unit("Unit $n");
        }
        $this->assertSame(10, $this->ok($this->parentCall('GET', '/units'))['active_units']);
        $this->ok($this->parentCall('POST', '/units', ['name' => 'One too many']), 403);
    }

    public function testRemovalIsBlockedWhileInUseAndSaysWhatUsesIt(): void
    {
        $this->plus();
        $key = $this->unit('Robux');
        $id = substr($key, 5);
        $choreId = $this->chore(['title' => 'Clean the car', 'value' => 400, 'currency' => $key]);
        $reward = $this->reward('Extra Robux', 100, $key);
        $goal = $this->parentGoal('Robux bundle', $key, 800);

        [$status, $body] = $this->parentCall('DELETE', "/units/$id");
        $this->assertSame(409, $status);
        foreach (['Clean the car', 'Extra Robux', 'Robux bundle'] as $what) {
            $this->assertStringContainsString($what, $body['error']);
        }
        $this->assertTrue($this->units()[$key][1], 'still active');

        $this->ok($this->parentCall('DELETE', "/chores/$choreId"));
        $this->ok($this->parentCall('DELETE', "/rewards/{$reward['id']}"));
        $this->ok($this->parentCall('DELETE', "/units/$id"), 409); // the live goal still blocks it
        $this->ok($this->parentCall('POST', "/goals/{$goal['id']}/cancel"));
        $this->ok($this->parentCall('DELETE', "/units/$id"));
        $this->assertFalse($this->units()[$key][1]);
    }

    // ---- renaming shows everywhere --------------------------------------------------------------------------

    public function testRenamingChangesTheNameEverywhereBecauseNothingStoresIt(): void
    {
        $key = $this->unit('minutes');
        $this->chore(['title' => 'Read 20 minutes', 'value' => 20, 'currency' => $key]);
        $this->clock->set(self::DEC1);
        $id = $this->row('Read 20 minutes')['id'];
        $this->done($id);

        $approvals = $this->approvals();
        $this->assertSame($key, $approvals['items'][0]['currency']);
        $this->assertSame([['key' => $key, 'name' => 'minutes', 'active' => true]], $approvals['units']);
        $this->approve($id);
        $this->assertContains('Earned 20 minutes — Read 20 minutes (Tue)', $this->activityText());
        $this->assertContains('Tue: Unlocked 20 minutes — 20 minutes to Spending', $this->activityText());

        $this->ok($this->parentCall('PUT', '/units/' . substr($key, 5), ['name' => 'screen-time minutes']));
        $this->assertContains('Earned 20 screen-time minutes — Read 20 minutes (Tue)', $this->activityText(), 'past activity shows the new name');
        $kid = $this->ok($this->kidCall('GET', '/kid/activity'));
        $this->assertContains('Earned 20 screen-time minutes — Read 20 minutes (Tue)', array_column($kid['activity'], 'text'));
        $this->assertSame('screen-time minutes', $kid['units'][0]['name']);
        $this->assertSame('screen-time minutes', $this->approvals()['units'][0]['name']);

        // The name is stored in exactly one place.
        foreach (['chores', 'chore_instances', 'ledger_entries', 'goals', 'rewards', 'reward_requests', 'bucket_settings'] as $table) {
            $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM $table WHERE currency LIKE '%minutes%'"), $table);
        }
    }

    // ---- a custom-unit chore through the whole money flow --------------------------------------------------

    public function testACustomUnitChoreGoesThroughPendingUnlockSplitAndSpending(): void
    {
        $key = $this->unit('minutes');
        $this->setBuckets($key, 10, 10);
        $this->chore(['title' => 'Make bed', 'value' => 10, 'currency' => 'points', 'required' => true]);
        $this->chore(['title' => 'Read', 'value' => 55, 'currency' => $key]);
        $this->clock->set(self::DEC1);

        $this->doAndApprove('Read');
        $this->assertBuckets(['pending' => 55], $key, 'earnings wait until the required chore is done');
        $day = $this->kidList($this->kid);
        $this->assertSame(55, $day['day']['locked'][$key]);
        $this->assertSame(55, $day['earned_today'][$key]);

        $this->doAndApprove('Make bed');
        // 55: 10% = 5.5 -> 5 to Savings, 5 to Giving, the rest (45, including the rounding) to Spending. Whole numbers, no cents.
        $this->assertBuckets(['spending' => 45, 'savings' => 5, 'giving' => 5], $key);
        $this->assertBuckets(['spending' => 10], 'points');
        $this->assertSame(45, $this->summary()['spending'][$key]);
        $this->assertSame([5, 5], [$this->summary()['savings'][$key], $this->summary()['giving'][$key]]);
    }

    public function testForfeitThenOverrideAndBackFillWorkForAUnit(): void
    {
        $key = $this->unit('minutes');
        $this->setBuckets($key, 10, 0);
        $this->chore(['title' => 'Make bed', 'value' => 10, 'currency' => 'points', 'required' => true]);
        $this->chore(['title' => 'Read', 'value' => 50, 'currency' => $key]);

        $this->clock->set(self::DEC1);
        $this->doAndApprove('Read'); // the bed is never done: pending
        $this->assertBuckets(['pending' => 50], $key);
        $this->clock->set(self::DEC2);
        $this->kidList($this->kid); // the day ended with a required chore undone: forfeited
        $this->assertSame('forfeited', $this->dayStatus('2026-12-01'));
        $this->assertBuckets([], $key, 'forfeited: it never reaches Spending or the buckets');

        // A parent override unlocks it later: reverse the forfeit, then the normal split.
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/days/2026-12-01/unlock", ['note' => 'Was sick']));
        $this->assertBuckets(['spending' => 45, 'savings' => 5], $key);
    }

    public function testBackFillingTheRequiredChoreUnlocksAForfeitedUnitDayWithTheSplit(): void
    {
        $key = $this->unit('minutes');
        $this->setBuckets($key, 10, 0);
        $this->chore(['title' => 'Make bed', 'value' => 10, 'currency' => 'points', 'required' => true]);
        $this->chore(['title' => 'Read', 'value' => 50, 'currency' => $key]);
        $this->clock->set(self::DEC1);
        $this->doAndApprove('Read');
        $this->clock->set(self::DEC2);
        $this->kidList($this->kid);
        $this->assertSame('forfeited', $this->dayStatus('2026-12-01'));

        $bed = null;
        foreach ($this->ok($this->parentCall('GET', "/kids/{$this->kidId}/history"))['days'] as $d) {
            if ($d['date'] === '2026-12-01') {
                $bed = array_values(array_filter($d['chores'], fn ($c) => $c['title'] === 'Make bed'))[0];
            }
        }
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/back-fill", ['slot_id' => $bed['slot_id'], 'date' => '2026-12-01']));
        $this->assertSame('unlocked', $this->dayStatus('2026-12-01'));
        $this->assertBuckets(['spending' => 45, 'savings' => 5], $key, 'the forfeit is reversed, then the normal split');
    }

    // ---- payouts, adjustments, leftovers ---------------------------------------------------------------------

    public function testPayoutsWorkForMoneyAndUnitsNeverPointsAndNeverMoreThanSpending(): void
    {
        $key = $this->unit('minutes');
        $this->fund($key, 90);
        $this->fund('points', 40);
        $this->fund('money', 500);

        $b = $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => $key, 'amount' => 30, 'note' => 'watched a show']))['balances'];
        $this->assertSame(60, $b['spending'][$key]);
        $this->assertSame([40, 500], [$b['spending']['points'], $b['spending']['money']], 'others untouched');
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => $key, 'amount' => 61]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => 'points', 'amount' => 5]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => 'money', 'amount' => 200]));
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['amount' => 100])); // money is the default
        $this->assertBuckets(['spending' => 200], 'money');
        $this->assertBuckets(['spending' => 60], $key);
        $this->assertBuckets(['spending' => 40], 'points');
        $this->assertContains('Paid out 30 minutes — watched a show', $this->activityText());
    }

    public function testAdjustingAndSavingsAndGivingWorkInAUnit(): void
    {
        $key = $this->unit('minutes');
        $this->fund($key, 40, null, 'savings');
        $this->fund($key, 25, null, 'giving');
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/savings-transfer", ['currency' => $key, 'amount' => 15]));
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/giving", ['currency' => $key, 'amount' => 26]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/adjust", ['currency' => $key, 'amount' => -26, 'note' => 'oops', 'bucket' => 'savings']), 422, 'never below zero');
        $this->assertBuckets(['savings' => 25, 'giving' => 25], $key);
    }

    public function testARemovedUnitsLeftoverStaysVisibleCanBePaidOutAndThenDisappears(): void
    {
        $key = $this->unit('minutes');
        $this->fund($key, 50);
        $this->setBuckets($key, 10, 0);
        $this->ok($this->parentCall('DELETE', '/units/' . substr($key, 5)));

        // Hidden from every choice, and no longer in the bucket settings.
        $this->assertArrayNotHasKey($key, $this->ok($this->parentCall('GET', "/kids/{$this->kidId}/buckets"))['buckets']);
        $this->ok($this->parentCall('PUT', "/kids/{$this->kidId}/buckets", [$key => ['savings_pct' => 5, 'giving_pct' => 0]]), 422);
        $this->ok($this->parentCall('POST', '/chores', ['title' => 'New', 'kid_ids' => [$this->kidId], 'value' => 5, 'currency' => $key]), 422);
        $this->ok($this->parentCall('POST', '/rewards', ['name' => 'R', 'cost' => 5, 'currency' => $key]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/goals", ['name' => 'G', 'currency' => $key, 'target' => 5]), 422);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM bucket_settings'), 'removing the unit clears its percentages');

        // The leftover is still there to see, adjust, and pay out.
        $this->assertSame([$key], array_values(array_diff($this->summary()['currencies'], ['points', 'money'])));
        $money = $this->ok($this->parentCall('GET', "/kids/{$this->kidId}/money"));
        $this->assertSame(50, $money['balances']['spending'][$key]);
        $this->assertSame([['key' => $key, 'name' => 'minutes', 'active' => false]], $money['units']);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/adjust", ['currency' => $key, 'amount' => -5, 'note' => 'fix']));
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => $key, 'amount' => 20]));
        $this->assertContains($key, $this->summary()['currencies']);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => $key, 'amount' => 25]));
        $this->assertNotContains($key, $this->summary()['currencies'], 'at zero it stops showing');
        $this->assertSame([], $this->kidList($this->kid)['units'] ?? [], 'and the kid is no longer told about it');
    }

    // ---- goals and rewards in a unit ------------------------------------------------------------------------

    public function testGoalsAndRewardsPricedInAUnitIncludingSaveForThis(): void
    {
        $this->plus();
        $key = $this->unit('Robux');
        $this->fund($key, 80);

        $reward = $this->reward('Skin', 50, $key);
        $row = array_column($this->ok($this->kidCall('GET', '/kid/rewards'))['rewards'], null, 'name')['Skin'];
        $this->assertSame([$key, true], [$row['currency'], $row['affordable']]);
        $req = $this->ok($this->kidCall('POST', "/kid/rewards/{$reward['id']}/request"), 201)['request'];
        $this->ok($this->parentCall('POST', "/reward-requests/{$req['id']}/approve"));
        $this->assertBuckets(['spending' => 30], $key);
        $this->assertContains('Reward: Skin — 50 Robux', $this->activityText());

        // Can't afford a second one: "Save for this" starts a goal in the same unit, already approved.
        $big = $this->reward('Battle pass', 100, $key);
        $this->ok($this->kidCall('POST', "/kid/rewards/{$big['id']}/request"), 422);
        $goal = $this->ok($this->kidCall('POST', "/kid/rewards/{$big['id']}/save"), 201)['goal'];
        $this->assertSame([$key, 100, 'active'], [$goal['currency'], $goal['target'], $goal['status']]);
        $this->fund($key, 70);
        $this->ok($this->moveToGoal($goal['id'], 100));
        $this->assertBuckets(['spending' => 0, 'goal' => 100], $key);
        $req = $this->ok($this->kidCall('POST', "/kid/rewards/{$big['id']}/request"), 201)['request'];
        $this->ok($this->parentCall('POST', "/reward-requests/{$req['id']}/approve"));
        $this->assertBuckets(['spending' => 0, 'goal' => 0], $key, 'paid from the reached goal first');
    }

    public function testMovingBetweenGoalsOnlyWorksWithinTheSameUnit(): void
    {
        $this->plus();
        $robux = $this->unit('Robux');
        $minutes = $this->unit('Minutes');
        $a = $this->parentGoal('Robux bundle', $robux, 500);
        $b = $this->parentGoal('More Robux', $robux, 500);
        $c = $this->parentGoal('Screen time', $minutes, 500);
        $this->fund($robux, 100);
        $this->ok($this->moveToGoal($a['id'], 100));
        $this->ok($this->kidCall('POST', "/kid/goals/{$a['id']}/move", ['action' => 'transfer', 'amount' => 40, 'to_goal_id' => $b['id']]));
        $this->assertSame(60, $this->pdo->query("SELECT SUM(amount) FROM ledger_entries WHERE goal_id = {$a['id']} AND bucket = 'goal'")->fetchColumn() + 0);
        [$status, $body] = $this->kidCall('POST', "/kid/goals/{$a['id']}/move", ['action' => 'transfer', 'amount' => 10, 'to_goal_id' => $c['id']]);
        $this->assertSame(422, $status, json_encode($body));
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM ledger_entries WHERE goal_id = {$c['id']}"));
    }

    // ---- another household's units, visibility -------------------------------------------------------------

    public function testAUnitFromAnotherHouseholdIsRejectedEverywhere(): void
    {
        [$otherParent] = $this->registerParent('dad@example.com');
        $theirs = $this->ok($this->call('POST', '/units', ['name' => 'Gems'], $otherParent), 201)['unit']['key'];
        $this->fund('points', 10);
        $mine = $this->unit('Robux');
        $this->fund($mine, 10);

        $this->ok($this->parentCall('POST', '/chores', ['title' => 'X', 'kid_ids' => [$this->kidId], 'value' => 5, 'currency' => $theirs]), 422);
        $this->ok($this->parentCall('POST', '/rewards', ['name' => 'X', 'cost' => 5, 'currency' => $theirs]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/goals", ['name' => 'X', 'currency' => $theirs, 'target' => 5]), 422);
        $this->ok($this->parentCall('PUT', "/kids/{$this->kidId}/buckets", [$theirs => ['savings_pct' => 5, 'giving_pct' => 0]]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/adjust", ['currency' => $theirs, 'amount' => 5, 'note' => 'x']), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/payout", ['currency' => $theirs, 'amount' => 5]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/savings-transfer", ['currency' => $theirs, 'amount' => 5]), 422);
        $this->ok($this->parentCall('POST', "/kids/{$this->kidId}/giving", ['currency' => $theirs, 'amount' => 5]), 422);
        $this->ok($this->parentCall('PUT', '/units/' . substr($theirs, 5), ['name' => 'Mine now']), 404);
        $this->ok($this->parentCall('DELETE', '/units/' . substr($theirs, 5)), 404);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM ledger_entries WHERE currency = '$theirs'"));

        // Even the ledger itself refuses.
        $this->expectException(\InvalidArgumentException::class);
        (new Ledger($this->pdo, $this->clock))->append($this->householdId, $this->kidId, $theirs, 'spending', 'parent_adjustment', 5);
    }

    public function testAKidSeesAUnitOnlyIfTheyUseIt(): void
    {
        $this->plus();
        $key = $this->unit('Robux');
        [$samId, $samLink] = $this->createKid($this->parent, 'Sam');
        $sam = $this->kidToken($samLink);
        $this->createChore($this->parent, [$samId], ['title' => 'Feed fish', 'value' => 5, 'currency' => 'points']);
        $this->chore(['title' => 'Clean out the car', 'value' => 400, 'currency' => $key]);

        $this->assertSame([$key], array_slice($this->summary()['currencies'], -1), 'Alex has a Robux chore');
        $samSummary = $this->ok($this->call('GET', '/kid/summary', [], $sam));
        $this->assertSame(['points'], array_slice($samSummary['summary']['currencies'], 0, 1));
        $this->assertNotContains($key, $samSummary['summary']['currencies']);
        $this->assertSame([], $samSummary['units'], 'Sam is not even told that Robux exists');
        $this->assertStringNotContainsString('Robux', json_encode($samSummary));
        $this->assertStringNotContainsString('Robux', json_encode($this->ok($this->call('GET', '/kid/today', [], $sam))));
        $this->assertStringNotContainsString('Robux', json_encode($this->ok($this->call('GET', '/kid/goals', [], $sam))));
        $this->assertStringNotContainsString('money', json_encode($samSummary));
    }

    public function testDisplayOrderIsPointsMoneyThenUnitsInCreationOrder(): void
    {
        $this->plus();
        $a = $this->unit('Alpha');
        $b = $this->unit('Beta');
        foreach ([$b, $a, 'money', 'points'] as $currency) { // used in the "wrong" order on purpose
            $this->fund($currency, 5);
        }
        $this->assertSame(['points', 'money', $a, $b], $this->summary()['currencies']);
        $this->reward('R-b', 5, $b);
        $this->reward('R-money', 5, 'money');
        $this->reward('R-a', 5, $a);
        $this->reward('R-points', 5, 'points');
        $this->assertSame(['R-points', 'R-money', 'R-a', 'R-b'], array_column($this->ok($this->parentCall('GET', '/rewards'))['rewards'], 'name'));
    }

    public function testCentralCurrencyRules(): void
    {
        $this->assertTrue(\App\Money\Currency::isPoints('points'));
        $this->assertFalse(\App\Money\Currency::isPoints('unit:3'));
        $this->assertSame([false, true, false], array_map([\App\Money\Currency::class, 'usesCents'], ['points', 'money', 'unit:3']));
        $this->assertSame([false, true, true], array_map([\App\Money\Currency::class, 'allowsPayout'], ['points', 'money', 'unit:3']));
        $this->assertSame(3, \App\Money\Currency::unitId('unit:3'));
        foreach (['unit:', 'unit:0', 'unit:x', 'Points', 'unit:3 ', '', 'unit:01'] as $bad) {
            $this->assertFalse(\App\Money\Currency::wellFormed($bad), $bad);
        }
    }
}
