<?php
declare(strict_types=1);

namespace Tests;

use App\Clock;
use App\Config;
use App\Seeder;

final class SeedGuardTest extends ApiTestCase
{
    private function notTestSite(): Config
    {
        return new Config(['db' => test_db_settings(), 'is_test_site' => false]);
    }

    public function testSeedRefusesOutsideTestSite(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is_test_site');
        (new Seeder($this->pdo, $this->notTestSite(), $this->clock))->seed();
    }

    public function testResetRefusesOutsideTestSiteAndKeepsData(): void
    {
        $this->registerParent();
        try {
            (new Seeder($this->pdo, $this->notTestSite(), $this->clock))->reset();
            $this->fail('reset should have refused');
        } catch (\RuntimeException) {
        }
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM parents')->fetchColumn());
    }

    public function testMissingOrNonTrueFlagCountsAsNotATestSite(): void
    {
        foreach ([[], ['is_test_site' => 'true'], ['is_test_site' => 1], ['is_test_site' => null]] as $values) {
            $this->assertFalse((new Config($values))->isTestSite());
        }
    }

    public function testSeedCreatesDemoHouseholdAndIsRepeatable(): void
    {
        $seeder = new Seeder($this->pdo, test_config(), $this->clock);
        $result = $seeder->seed();
        $this->assertTrue($result['created']);
        $this->assertSame(['Alex', 'Sam', 'Riley'], array_keys($result['kid_links']));
        $this->assertFalse($seeder->seed()['created'], 'second run does nothing');

        [$status, $body] = $this->call('POST', '/login', ['email' => 'test@example.com', 'password' => 'Correct-Horse-42']);
        $this->assertSame(200, $status);
        $this->assertSame('America/New_York', $body['household']['timezone']);
        [$status] = $this->call('POST', '/login', ['email' => 'parent2@example.com', 'password' => 'Correct-Horse-42']);
        $this->assertSame(200, $status);
        [$status] = $this->call('POST', '/kid/login', ['link_token' => $result['kid_links']['Sam'], 'pin' => '1234']);
        $this->assertSame(200, $status);
    }

    public function testSeedCreatesTheDemoChoresMoneyAndExamples(): void
    {
        $result = (new Seeder($this->pdo, test_config(), $this->clock))->seed();
        $alex = $this->kidToken($result['kid_links']['Alex']);
        $sam = $this->kidToken($result['kid_links']['Sam']);
        $day = $this->kidList($alex);
        $this->assertSame(
            ['Brush teeth / Morning', 'Brush teeth / Evening', 'Clean out the car', 'Feed the fish', 'Get dressed', 'Make bed', 'Pack backpack', 'Rake the front yard', 'Read 20 minutes', 'Walk the dog / Morning', 'Walk the dog / Evening'],
            array_values(array_filter($this->titles($day), fn ($t) => true))
        );
        $byTitle = [];
        foreach ($day['chores'] as $c) {
            $byTitle[$c['title'] . ($c['slot_label'] ? '/' . $c['slot_label'] : '')] = $c;
        }
        $this->assertSame([10, 'points'], [$byTitle['Make bed']['value'], $byTitle['Make bed']['currency']]);
        $this->assertSame([50, 'money'], [$byTitle['Walk the dog/Morning']['value'], $byTitle['Walk the dog/Morning']['currency']]);
        $this->assertSame([500, 'money'], [$byTitle['Rake the front yard']['value'], $byTitle['Rake the front yard']['currency']]);
        // Phase 4.5: Alex's custom-unit chores.
        $units = array_column($this->pdo->query('SELECT name, id, active FROM custom_units')->fetchAll(), null, 'name');
        $this->assertSame(['minutes', 'Robux', 'Gems'], array_keys($units));
        $this->assertSame([20, 'unit:' . $units['minutes']['id']], [$byTitle['Read 20 minutes']['value'], $byTitle['Read 20 minutes']['currency']]);
        $this->assertSame([400, 'unit:' . $units['Robux']['id']], [$byTitle['Clean out the car']['value'], $byTitle['Clean out the car']['currency']]);
        $this->assertSame([1, 1, 0], [(int) $units['minutes']['active'], (int) $units['Robux']['active'], (int) $units['Gems']['active']], 'Gems was removed');
        $this->assertSame(15, (int) $this->pdo->query("SELECT SUM(amount) FROM ledger_entries WHERE currency = 'unit:{$units['Gems']['id']}'")->fetchColumn(), 'a leftover to pay out');
        $this->assertNull($byTitle['Brush teeth/Morning']['value']);
        $this->assertSame('08:00', $byTitle['Brush teeth/Morning']['due_by']);
        $this->assertTrue($byTitle['Feed the fish']['auto_approve']);
        $this->assertSame('Sunday', date('l', strtotime($byTitle['Rake the front yard']['due_date'])));
        $this->assertGreaterThanOrEqual($day['today'], $byTitle['Rake the front yard']['due_date']);
        $this->assertSame(11, $this->countRows('SELECT COUNT(DISTINCT group_id) FROM chores'));
        $this->assertSame(14, $this->countRows('SELECT COUNT(*) FROM chores'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM chores WHERE title = 'Walk the dog'"), 'money jobs are Alex\'s only');

        // Sam: points only, no goals or challenges.
        $samTitles = $this->titles($this->kidList($sam));
        $this->assertSame(['Brush teeth / Morning', 'Brush teeth / Evening', 'Feed the fish', 'Make bed'], $samTitles);
        $samSummary = $this->call('GET', '/kid/summary', [], $sam)[1];
        $this->assertSame(['points'], $samSummary['summary']['currencies'], 'Sam never sees minutes, Robux, or money');
        $this->assertSame([], $samSummary['units']);

        // Required: Make bed and both Brush teeth slots.
        $this->assertSame(['Brush teeth', 'Make bed'], $this->pdo->query("SELECT DISTINCT title FROM chores WHERE is_required = 1 ORDER BY title")->fetchAll(\PDO::FETCH_COLUMN));

        // Money setup.
        $this->assertSame('plus', $this->pdo->query('SELECT plan FROM households')->fetchColumn(), 'a plan that allows several goals');
        $this->assertSame([[10, 10]], array_map(fn ($r) => [(int) $r['savings_pct'], (int) $r['giving_pct']], $this->pdo->query("SELECT savings_pct, giving_pct FROM bucket_settings WHERE currency = 'money'")->fetchAll()));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM bucket_settings'), 'no settings for points, none for Sam');
        $this->assertSame([['Ice cream trip', 200], ['Pick the movie', 50], ['Stay up 30 minutes late', 100]],
            array_map(fn ($r) => [$r['name'], (int) $r['cost']], $this->pdo->query("SELECT name, cost FROM rewards ORDER BY name")->fetchAll()));
        $goals = $this->pdo->query("SELECT name, currency, target, status, link FROM goals ORDER BY id")->fetchAll();
        $this->assertSame([['New game', 'money', 2000, 'active', null], ['Baseball bat', 'money', 4500, 'active', 'https://www.dickssportinggoods.com/p/example-baseball-bat'], ['Robux bundle', 'unit:' . $units['Robux']['id'], 1000, 'active', null]],
            array_map(fn ($g) => [$g['name'], $g['currency'], (int) $g['target'], $g['status'], $g['link']], $goals));
        $challenges = $this->pdo->query('SELECT reward_name, repeat_type, target_count FROM challenges ORDER BY id')->fetchAll();
        $this->assertSame([['Open gym', 'weekly', 7], ['30 minutes of TV after school', 'daily', 3]], array_map(fn ($c) => [$c['reward_name'], $c['repeat_type'], (int) $c['target_count']], $challenges));
        $this->assertSame(3, $this->countRows('SELECT COUNT(*) FROM challenge_chores WHERE challenge_id = 2'));
    }

    public function testResetWipesDataThenReseeds(): void
    {
        $this->registerParent('someone@example.com');
        $seeder = new Seeder($this->pdo, test_config(), $this->clock);
        $seeder->reset();
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM parents')->fetchColumn());
        $this->assertSame(10, (int) $this->pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn(), 'migration history kept');
        $this->assertTrue($seeder->seed()['created']);
    }

    /** The real command-line scripts, run as separate processes, with a config file that is NOT a test site. */
    public function testDemoKidsHaveSimpleFixedLinksThatSurviveAReset(): void
    {
        $seeder = new Seeder($this->pdo, test_config(), $this->clock);
        $this->assertSame(['Alex' => 'alex_test', 'Sam' => 'sam_test', 'Riley' => 'riley_test'], $seeder->seed()['kid_links']);
        $this->assertNotEmpty($this->kidToken('alex_test'));
        $seeder->reset();
        $this->assertSame(['Alex' => 'alex_test', 'Sam' => 'sam_test', 'Riley' => 'riley_test'], $seeder->seed()['kid_links']);
        $this->assertNotEmpty($this->kidToken('sam_test'), 'same link after a reset');
        // Real kids still get long random links.
        [$token] = $this->registerParent('real@example.com');
        [, $link] = $this->createKid($token, 'Alex');
        $this->assertGreaterThan(40, strlen($link));
    }

    /** Runs scripts/reset.php against the test database with the given arguments; returns [exit code, output]. */
    private function runReset(string $args = ''): array
    {
        $dir = sys_get_temp_dir() . '/choretest_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $cfg = $dir . '/config.php';
        file_put_contents($cfg, '<?php return ' . var_export(['db' => test_db_settings(), 'is_test_site' => true], true) . ';');
        exec('CHORE_CONFIG=' . escapeshellarg($cfg) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/scripts/reset.php') . ' ' . $args . ' 2>&1', $out, $code);
        unlink($cfg);
        rmdir($dir);
        return [$code, implode("\n", $out)];
    }

    public function testResetDoesNothingWithoutYesAndShowsWhatItWouldDelete(): void
    {
        $this->registerParent('mine@example.com');
        [$code, $out] = $this->runReset();
        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('permanently deletes EVERYTHING', $out);
        $this->assertStringContainsString('1 parents', $out);
        $this->assertStringContainsString('Nothing was deleted', $out);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM parents'));
    }

    public function testResetRefusesARealTestingSiteUnlessToldTwice(): void
    {
        $this->registerParent('mine@example.com'); // not a demo account: someone is really using this site
        [$code, $out] = $this->runReset('--yes');
        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('looks like real testing', $out);
        $this->assertStringContainsString('accounts other than the two demo parents', $out);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM parents WHERE email = 'mine@example.com'"), 'nothing deleted');

        [$code] = $this->runReset('--yes --delete-my-testing-data');
        $this->assertSame(0, $code);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM parents WHERE email = 'mine@example.com'"));
        $this->assertSame(2, $this->countRows('SELECT COUNT(*) FROM parents'), 'demo parents re-created');
    }

    public function testResetNeedsOnlyYesOnAFreshlySeededSite(): void
    {
        (new Seeder($this->pdo, test_config(), $this->clock))->seed();
        [$code] = $this->runReset('--yes');
        $this->assertSame(0, $code, 'untouched demo data can be reset with just --yes');
    }

    public function testResetRefusesOnceTheDemoFamilyHasBeenUsed(): void
    {
        $result = (new Seeder($this->pdo, test_config(), $this->clock))->seed();
        $this->clock->set('2026-12-02 15:00:00');
        $alex = $this->kidToken($result['kid_links']['Alex']);
        $row = array_values(array_filter($this->kidList($alex)['chores'], fn ($c) => $c['title'] === 'Feed the fish'))[0];
        $this->call('POST', "/kid/instances/{$row['id']}/done", [], $alex);
        [$code, $out] = $this->runReset('--yes');
        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('chores have been done or approved', $out);
        $this->assertGreaterThan(0, $this->countRows("SELECT COUNT(*) FROM chore_instances WHERE status <> 'assigned'"), 'nothing deleted');
    }

    public function testCommandLineScriptsRefuseWithoutTestSiteFlag(): void
    {
        $db = test_db_settings();
        $dir = sys_get_temp_dir() . '/choretest_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $cfg = $dir . '/config.php';
        file_put_contents($cfg, '<?php return ' . var_export(['db' => $db, 'is_test_site' => false], true) . ';');

        $this->registerParent();
        foreach (['seed.php', 'reset.php'] as $script) {
            $cmd = 'CHORE_CONFIG=' . escapeshellarg($cfg) . ' ' . escapeshellarg(PHP_BINARY) . ' '
                . escapeshellarg(dirname(__DIR__) . '/scripts/' . $script) . ' 2>&1';
            exec($cmd, $out, $code);
            $this->assertNotSame(0, $code, "$script should fail");
            $this->assertStringContainsString('Refusing to run', implode("\n", $out));
            $out = [];
        }
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM parents')->fetchColumn(), 'data untouched');
        unlink($cfg);
        rmdir($dir);
    }
}
