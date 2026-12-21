<?php
declare(strict_types=1);

// Usage: php scripts/reset.php --yes                          (TEST SITE ONLY)
//        php scripts/reset.php --yes --delete-my-testing-data  (only if the site holds testing you want to lose)
// Deletes ALL app data and re-creates the demo household. It shows what it would delete and does nothing
// until you confirm with --yes; if the site looks like it is being really tested, it needs the second flag too.
require __DIR__ . '/../api/bootstrap.php';

use App\Clock;
use App\Config;
use App\Database;
use App\Seeder;

try {
    $config = Config::load();
    \App\TestSiteGuard::assert($config);
    $seeder = new Seeder(Database::connect($config), $config, new Clock());
    $args = array_slice($argv, 1);
    echo "This permanently deletes EVERYTHING in the test database:\n";
    foreach ($seeder->counts() as $label => $n) {
        echo "  $n $label\n";
    }
    if (!in_array('--yes', $args, true)) {
        echo "\nNothing was deleted. If you really want to wipe it, run again with --yes\n";
        exit(1);
    }
    $reasons = $seeder->signsOfRealTesting();
    if ($reasons && !in_array('--delete-my-testing-data', $args, true)) {
        echo "\nThis looks like real testing, not just demo data: " . implode('; ', $reasons) . ".\n";
        echo "Nothing was deleted. Only if you are sure you want to lose it, add --delete-my-testing-data\n";
        exit(1);
    }
    $seeder->reset();
    $result = $seeder->seed();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
$base = rtrim((string) $config->get('app_url', 'https://YOUR-TEST-SITE'), '/');
echo "All data deleted and demo household re-created.\n";
echo "Parents: test@example.com and parent2@example.com, password Correct-Horse-42\n";
echo "Kids (PIN 1234):\n";
foreach ($result['kid_links'] as $nickname => $token) {
    echo "  $nickname: $base/#/k/$token\n";
}
