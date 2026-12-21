<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Clock;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Money\Plans;
use App\Services;
use PDO;

/** Settings → Units: a household's custom units. (Every signed-in response also carries the list as `units`.) */
final class UnitController extends BaseController
{
    public function __construct(PDO $pdo, Config $config, Clock $clock, Auth $auth, private Services $services)
    {
        parent::__construct($pdo, $config, $clock, $auth);
    }

    /** The active and removed units come back as `units` on every response; this adds how many the plan allows. */
    public function index(Request $r): Response
    {
        $ctx = $this->parent($r);
        return new Response(200, $this->limits($ctx['household_id']));
    }

    public function create(Request $r): Response
    {
        $ctx = $this->parent($r);
        $unit = $this->services->units->create($ctx['household_id'], $r->str('name'));
        return new Response(201, ['unit' => $unit] + $this->limits($ctx['household_id']));
    }

    public function rename(Request $r, array $p): Response
    {
        $ctx = $this->parent($r);
        return new Response(200, ['unit' => $this->services->units->rename($ctx['household_id'], (int) $p['id'], $r->str('name'))] + $this->limits($ctx['household_id']));
    }

    public function remove(Request $r, array $p): Response
    {
        $ctx = $this->parent($r);
        $this->services->units->remove($ctx['household_id'], (int) $p['id']);
        return new Response(200, $this->limits($ctx['household_id']));
    }

    /** @return array{max_units:int, active_units:int} */
    private function limits(int $householdId): array
    {
        $plan = $this->household($householdId)['plan'];
        return ['max_units' => Plans::maxCustomUnits($plan), 'active_units' => count($this->services->units->list($householdId))];
    }
}
