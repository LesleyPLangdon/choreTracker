<?php
declare(strict_types=1);

namespace App;

use App\HouseholdTime;
use App\Support\Tokens;
use PDO;

/** Demo data for the TEST SITE ONLY. Every public method checks TestSiteGuard first. */
final class Seeder
{
    public const PARENT_PASSWORD = 'Correct-Horse-42';
    public const KID_PIN = '1234';

    public function __construct(private PDO $pdo, private Config $config, private Clock $clock) {}

    /** What is in the database right now, in plain words, for the reset script's warning. @return array<string,int> */
    public function counts(): array
    {
        $out = [];
        foreach (['parents' => 'parents', 'kids' => 'kids', 'chores' => 'chores', 'ledger_entries' => 'money/point entries', 'goals' => 'goals', 'rewards' => 'rewards'] as $table => $label) {
            $out[$label] = (int) $this->pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        }
        return $out;
    }

    /**
     * Signs that the site is being used for real testing, not just freshly seeded. reset.php refuses to wipe a site like
     * this unless it is told, in so many words, to delete the testing data.
     * @return list<string>
     */
    public function signsOfRealTesting(): array
    {
        $reasons = [];
        $one = fn (string $sql) => (int) $this->pdo->query($sql)->fetchColumn();
        if ($one("SELECT COUNT(*) FROM parents WHERE email NOT IN ('test@example.com', 'parent2@example.com')") > 0) {
            $reasons[] = 'there are accounts other than the two demo parents';
        }
        if ($one("SELECT COUNT(*) FROM kids WHERE nickname NOT IN ('Alex', 'Sam', 'Riley')") > 0) {
            $reasons[] = 'there are kids other than the demo kids';
        }
        if ($one("SELECT COUNT(*) FROM chore_instances WHERE status IN ('reported_done', 'approved', 'sent_back')") > 0
            || $one("SELECT COUNT(*) FROM ledger_entries WHERE entry_type <> 'parent_adjustment'") > 0) {
            $reasons[] = 'chores have been done or approved, or money has moved';
        }
        return $reasons;
    }

    /** Wipe all app data (keeps the schema and migration history). */
    public function reset(): void
    {
        TestSiteGuard::assert($this->config);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if ($table !== 'schema_migrations') {
                $this->pdo->exec('TRUNCATE TABLE `' . str_replace('`', '', $table) . '`');
            }
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Create the demo household. Safe to repeat: does nothing if the demo parent already exists.
     * @return array{created:bool, kid_links:array<string,string>}  kid nickname => link token (only when created)
     */
    public function seed(): array
    {
        TestSiteGuard::assert($this->config);
        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM parents WHERE email = ?');
        $exists->execute(['test@example.com']);
        if ((int) $exists->fetchColumn() > 0) {
            return ['created' => false, 'kid_links' => []];
        }
        $now = $this->clock->nowSql();
        // A paid plan, so the demo kid can have several goals at once (moving money between goals can be tried).
        $this->pdo->prepare('INSERT INTO households (name, timezone, day_end_time, plan, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Demo Family', 'America/New_York', '00:00:00', 'plus', $now, $now]);
        $householdId = (int) $this->pdo->lastInsertId();
        $parent = $this->pdo->prepare('INSERT INTO parents (household_id, email, password_hash, display_name, created_at) VALUES (?, ?, ?, ?, ?)');
        $parent->execute([$householdId, 'test@example.com', password_hash(self::PARENT_PASSWORD, PASSWORD_DEFAULT), 'Test Parent', $now]);
        $parent->execute([$householdId, 'parent2@example.com', password_hash(self::PARENT_PASSWORD, PASSWORD_DEFAULT), 'Second Parent', $now]);

        $links = [];
        $kidIds = [];
        $kid = $this->pdo->prepare(
            'INSERT INTO kids (household_id, nickname, avatar, avatar_enabled, avatar_enabled_at, pin_hash, link_token_hash, active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );
        // Alex and Riley play the avatar game; Sam has it off. Riley has no approved chores yet (the first-day flow).
        foreach ([['Alex', '🦊', 1], ['Sam', '🐼', 0], ['Riley', '🐸', 1]] as [$nickname, $avatar, $game]) {
            // TEST SITE ONLY, and only demo kids: a simple, fixed link (alex_test, sam_test) so it never has to be copied or hunted for.
            // Real kids always get long random links (KidController); this is safe only because the seed refuses to run off the test site.
            $token = strtolower($nickname) . '_test';
            $kid->execute([$householdId, $nickname, $avatar, $game, $game ? $now : null, password_hash(self::KID_PIN, PASSWORD_DEFAULT), Tokens::hash($token), $now, $now]);
            $links[$nickname] = $token;
            $kidIds[] = (int) $this->pdo->lastInsertId();
        }
        $parentId = (int) $this->pdo->query('SELECT id FROM parents ORDER BY id LIMIT 1')->fetchColumn();
        $this->seedChores($householdId, $kidIds, $parentId);
        return ['created' => true, 'kid_links' => $links];
    }

    /**
     * Demo chores and money. Kid 1 (Alex) uses points, money, and the custom units "minutes" and "Robux" (plus a removed unit with a small leftover); kid 2 (Sam) uses points only. Everyday chores are for
     * both kids; the money jobs and the challenge chores are Alex's.
     */
    private function seedChores(int $householdId, array $kidIds, int $parentId): void
    {
        $sv = new Services($this->pdo, $this->clock);
        $chores = $sv->chores;
        [$alex, $sam, $riley] = $kidIds;
        $time = $chores->householdTime($householdId);
        // The coming Sunday (today, if today is Sunday).
        $today = $time->today();
        $untilSunday = (7 - HouseholdTime::isoWeekday($today)) % 7;
        $sunday = (new \DateTimeImmutable($today))->modify("+$untilSunday days")->format('Y-m-d');

        $both = ['kid_ids' => [$alex, $sam]];
        $alexOnly = ['kid_ids' => [$alex]];
        $make = fn (array $chore, array $who) => $chores->create($householdId, $chore + $who);
        $make(['title' => 'Make bed', 'value' => 10, 'currency' => 'points', 'required' => true], $both);
        $make(['title' => 'Brush teeth', 'required' => true, 'slots' => [
            ['label' => 'Morning', 'due_by' => '08:00'],
            ['label' => 'Evening', 'available_from' => '18:00'],
        ]], $both);
        $make(['title' => 'Feed the fish', 'value' => 5, 'currency' => 'points', 'auto_approve' => true], $both);
        $make(['title' => 'Walk the dog', 'value' => 50, 'currency' => 'money', 'slots' => [['label' => 'Morning'], ['label' => 'Evening']]], $alexOnly);
        $make(['title' => 'Rake the front yard', 'schedule_type' => 'one_off', 'due_date' => $sunday, 'value' => 500, 'currency' => 'money'], $alexOnly);
        $make(['title' => 'Get dressed', 'days' => [1, 2, 3, 4, 5]], $alexOnly);
        $make(['title' => 'Pack backpack', 'days' => [1, 2, 3, 4, 5]], $alexOnly);

        $make(['title' => 'Water the plants', 'value' => 10, 'currency' => 'points'], ['kid_ids' => [$riley]]);
        $make(['title' => 'Set the table', 'value' => 15, 'currency' => 'points'], ['kid_ids' => [$riley]]);

        // Alex's avatar: a week of rank days and some game points (given as a parent adjustment), two purchases, built.
        $sv->crew->adjustDays($alex, $parentId, 8, 'Demo: a head start');
        $sv->crew->append($alex, 200, 'adjust', ['note' => 'Demo: a head start', 'parent_id' => $parentId]);
        $sv->shop->buy($alex, 'top-hoodie');
        $sv->shop->buy($alex, 'earrings-studs');
        $sv->shop->saveLook($alex, [
            'body' => 0, 'skin' => 'medium', 'fantasy' => null, 'face' => 'face-1', 'eye' => 0, 'hair' => 'bun', 'hairColor' => 1,
            'wear' => ['top' => 'top-hoodie', 'jacket' => null, 'bottoms' => 'bottoms-jeans', 'dress' => null, 'shoes' => 'shoes-sneakers',
                'hat' => null, 'held' => null, 'earrings' => 'earrings-studs', 'necklace' => null, 'bracelet' => null, 'glasses' => null],
            'colors' => ['top-hoodie' => ['main' => 7], 'shoes-sneakers' => ['main' => 0, 'accent' => 7]],
        ]);
        foreach (array_keys($sv->crew->milestones($alex)) as $m) {
            $sv->crew->seen($alex, $m);
        }

        // Custom units (Phase 4.5). Alex uses both; Sam stays points-only and never sees them.
        $minutes = $sv->units->create($householdId, 'minutes')['key'];
        $robux = $sv->units->create($householdId, 'Robux')['key'];
        $make(['title' => 'Read 20 minutes', 'value' => 20, 'currency' => $minutes], $alexOnly);
        $make(['title' => 'Clean out the car', 'schedule_type' => 'one_off', 'value' => 400, 'currency' => $robux], $alexOnly);
        // A removed unit with a small leftover, to try "the leftover stays visible so a parent can pay it out".
        $gems = $sv->units->create($householdId, 'Gems')['key'];
        $sv->wallet->adjust($householdId, $parentId, $alex, 'spending', $gems, 15, 'Leftover from a unit that was removed');
        $sv->units->remove($householdId, (int) substr($gems, 5));

        // Alex: 10% Savings and 10% Giving on money; nothing on points.
        $sv->buckets->set($alex, 'money', 10, 10);

        // Rewards (everyone can see them).
        foreach ([['Pick the movie', 50], ['Stay up 30 minutes late', 100], ['Ice cream trip', 200]] as [$name, $cost]) {
            $sv->rewards->create($householdId, ['name' => $name, 'cost' => $cost, 'currency' => 'points']);
        }

        // Alex's approved goals (the household is on a plan that allows several).
        $sv->goals->create($householdId, $alex, ['name' => 'New game', 'currency' => 'money', 'target' => 2000], $parentId);
        $sv->goals->create($householdId, $alex, ['name' => 'Baseball bat', 'currency' => 'money', 'target' => 4500,
            'link' => 'https://www.dickssportinggoods.com/p/example-baseball-bat'], $parentId);

        $sv->goals->create($householdId, $alex, ['name' => 'Robux bundle', 'currency' => $robux, 'target' => 1000], $parentId);

        // The two example challenges, for Alex.
        $group = function (string $title) {
            $stmt = $this->pdo->prepare('SELECT group_id FROM chores WHERE title = ? ORDER BY id LIMIT 1');
            $stmt->execute([$title]);
            return (string) $stmt->fetchColumn();
        };
        $sv->challenges->create($householdId, [
            'kid_id' => $alex, 'reward_name' => 'Open gym', 'target_count' => 7, 'chore_group_ids' => [$group('Walk the dog')],
            'repeat_type' => 'weekly', 'start_weekday' => 5, 'start_time' => '17:00', 'end_weekday' => 5, 'end_time' => '17:00',
        ]);
        $sv->challenges->create($householdId, [
            'kid_id' => $alex, 'reward_name' => '30 minutes of TV after school', 'target_count' => 3,
            'chore_group_ids' => [$group('Get dressed'), $group('Brush teeth'), $group('Pack backpack')],
            'repeat_type' => 'daily', 'days' => [1, 2, 3, 4, 5], 'start_time' => '06:00', 'end_time' => '07:30',
        ]);
    }
}
