<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Clock;
use App\Config;
use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Money\Plans;
use App\Services;
use PDO;

/** The avatar and shop: the kid's screen, and a parent's balance, adjustments, and refunds. */
final class AvatarController extends BaseController
{
    public function __construct(PDO $pdo, Config $config, Clock $clock, Auth $auth, private Services $sv)
    {
        parent::__construct($pdo, $config, $clock, $auth);
    }

    /** Public: it only describes the art and prices. */
    public function catalog(Request $r): Response
    {
        return new Response(200, $this->sv->catalog->data());
    }

    // ---- kid -----------------------------------------------------------------------------------------

    public function show(Request $r): Response
    {
        $kidId = $this->kidOn($r);
        return new Response(200, $this->state($kidId) + [
            'news' => $this->sv->crew->news($kidId),
            'latest' => $this->sv->crew->activity($kidId, 3),
        ]);
    }

    public function saveLook(Request $r): Response
    {
        $kidId = $this->kidOn($r);
        return new Response(200, ['look' => $this->sv->shop->saveLook($kidId, $r->input('look'))]);
    }

    public function buy(Request $r): Response
    {
        $kidId = $this->kidOn($r);
        $this->sv->shop->buy($kidId, $r->str('item'));
        return new Response(200, $this->state($kidId));
    }

    public function seen(Request $r): Response
    {
        $kidId = $this->kidOn($r);
        $this->sv->crew->seen($kidId, $r->str('milestone'));
        return new Response(200, ['news' => $this->sv->crew->news($kidId)]);
    }

    // ---- parent --------------------------------------------------------------------------------------

    public function overview(Request $r, array $p): Response
    {
        $ctx = $this->parent($r);
        $kidId = $this->parentsKid($ctx['household_id'], (int) $p['id']);
        if ((int) $this->sv->crew->kid($kidId)['avatar_enabled'] !== 1) {
            return new Response(200, ['on' => false]);
        }
        $this->sv->crew->check($kidId);
        $time = $this->sv->chores->householdTime($ctx['household_id']);
        return new Response(200, ['on' => true] + $this->state($kidId) + [
            'activity' => array_map(fn ($a) => $a + ['at_local' => $time->utcToLocal($a['at'])], $this->sv->crew->activity($kidId)),
            'purchases' => $this->sv->shop->purchases($kidId),
            'price_guide' => $this->sv->catalog->priceGuide(),
        ]);
    }

    public function adjustPoints(Request $r, array $p): Response
    {
        $ctx = $this->parent($r);
        $kidId = $this->parentsKidOn($ctx['household_id'], (int) $p['id']);
        $amount = $r->input('amount');
        if (!is_int($amount) || $amount === 0 || abs($amount) > 100000) {
            throw new ApiException(422, 'Enter a whole number of game points.');
        }
        $note = $r->str('note');
        if ($note === '' || mb_strlen($note) > 200) {
            throw new ApiException(422, 'Add a short note (up to 200 characters).');
        }
        \App\Money\Locks::kid($this->pdo, $kidId, function () use ($kidId, $amount, $note, $ctx) {
            if ($amount < 0 && $this->sv->crew->balance($kidId) + $amount < 0) {
                throw new ApiException(422, "That would take game points below zero.");
            }
            $this->sv->crew->append($kidId, $amount, 'adjust', ['note' => $note, 'parent_id' => $ctx['parent_id']]);
        });
        return new Response(200, ['balance' => $this->sv->crew->balance($kidId)]);
    }

    public function adjustDays(Request $r, array $p): Response
    {
        $ctx = $this->parent($r);
        $kidId = $this->parentsKidOn($ctx['household_id'], (int) $p['id']);
        $days = $r->input('days');
        if (!is_int($days)) {
            throw new ApiException(422, 'Enter a whole number of days.');
        }
        \App\Money\Locks::kid($this->pdo, $kidId, fn () => $this->sv->crew->adjustDays($kidId, $ctx['parent_id'], $days, $r->str('note')));
        return new Response(200, ['days' => $this->sv->crew->days($kidId)]);
    }

    public function refund(Request $r, array $p): Response
    {
        $ctx = $this->parent($r);
        $kidId = $this->parentsKidOn($ctx['household_id'], (int) $p['id']);
        $this->sv->shop->refund($kidId, $ctx['parent_id'], (int) $p['purchase']);
        return new Response(200, ['balance' => $this->sv->crew->balance($kidId)]);
    }

    // ---- internals -----------------------------------------------------------------------------------

    private function state(int $kidId): array
    {
        $crew = $this->sv->crew;
        $milestones = $crew->milestones($kidId);
        return [
            'unlocked' => isset($milestones['avatar']),
            'look' => $crew->look($kidId),
            'balance' => $crew->balance($kidId),
            'days' => $crew->days($kidId),
            'rank' => $crew->rank($milestones),
            'stars' => $crew->stars($milestones),
            'owned' => $this->sv->shop->owned($kidId),
        ];
    }

    /** The signed-in kid, if their avatar is on. */
    private function kidOn(Request $r): int
    {
        $ctx = $this->auth->authenticate($r, 'kid');
        $this->requireOn($ctx['household_id'], $ctx['kid_id']);
        $this->sv->crew->check($ctx['kid_id']);
        return $ctx['kid_id'];
    }

    private function parentsKid(int $householdId, int $kidId): int
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM kids WHERE id = ? AND household_id = ?');
        $stmt->execute([$kidId, $householdId]);
        if (!$stmt->fetchColumn()) {
            throw new ApiException(404, 'Kid not found.');
        }
        return $kidId;
    }

    private function parentsKidOn(int $householdId, int $kidId): int
    {
        $this->parentsKid($householdId, $kidId);
        $this->requireOn($householdId, $kidId);
        return $kidId;
    }

    private function requireOn(int $householdId, int $kidId): void
    {
        if (!Plans::allowsAvatar($this->household($householdId)['plan']) || (int) $this->sv->crew->kid($kidId)['avatar_enabled'] !== 1) {
            throw new ApiException(403, 'The avatar is turned off.');
        }
    }
}
