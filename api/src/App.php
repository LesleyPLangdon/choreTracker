<?php
declare(strict_types=1);

namespace App;

use App\Controllers\AccountController;
use App\Controllers\AvatarController;
use App\Controllers\ChallengeController;
use App\Controllers\ChoreController;
use App\Controllers\DayController;
use App\Controllers\GoalController;
use App\Controllers\HouseholdController;
use App\Controllers\InviteController;
use App\Controllers\KidAuthController;
use App\Controllers\KidController;
use App\Controllers\MoneyController;
use App\Controllers\PasswordController;
use App\Controllers\RewardController;
use App\Controllers\RulesController;
use App\Controllers\UnitController;
use App\Controllers\StatusController;
use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Mail\Mailer;
use App\Mail\PhpMailer;
use App\Rules\Settler;
use PDO;

/** Wires everything together. `handle()` turns a Request into a Response (no HTTP needed, so tests call it directly). */
final class App
{
    public readonly Auth $auth;
    public readonly Services $services;
    public readonly Settler $settler;
    private Router $router;
    private ?Mailer $mailer;

    public function __construct(public readonly PDO $pdo, public readonly Config $config, public readonly Clock $clock, ?Mailer $mailer = null)
    {
        // No sending address in config.php = no password emails (tests pass their own mailer).
        $from = (string) $config->get('mail_from', '');
        $this->mailer = $mailer ?? (filter_var($from, FILTER_VALIDATE_EMAIL) ? new PhpMailer($from) : null);
        $this->auth = new Auth($pdo, $clock);
        $this->router = new Router();
        $this->routes();
        // Every authenticated request first settles any household days that have ended (see Settler).
        $this->auth->onAuthenticated(function (int $householdId): void {
            try {
                $this->settler->settleHousehold($householdId);
            } catch (\Throwable $e) {
                error_log('Chore Tracker settle error: ' . $e); // never block the request itself
            }
            try {
                $this->services->challenges->refreshHousehold($householdId); // challenge periods are made on demand too
            } catch (\Throwable $e) {
                error_log('Chore Tracker challenge error: ' . $e);
            }
        });
    }

    /** Builds the app from config.php, honouring `simulated_now` on test sites only. */
    public static function fromConfig(Config $config): self
    {
        $clock = new Clock();
        $sim = $config->get('simulated_now');
        if ($config->isTestSite() && is_string($sim) && $sim !== '') {
            $clock->set($sim);
        }
        return new self(Database::connect($config), $config, $clock);
    }

    public function handle(Request $request): Response
    {
        try {
            $cors = $this->corsHeaders($request);
            if ($request->method === 'OPTIONS') {
                return new Response(204, [], $cors);
            }
            $this->auth->context = null;
            $response = $this->router->dispatch($request);
            return new Response($response->status, $this->withUnits($response), $cors + $response->headers);
        } catch (ApiException $e) {
            return new Response($e->status, ['error' => $e->getMessage()] + $e->extra, $this->corsHeaders($request));
        } catch (\Throwable $e) {
            error_log('Chore Tracker error: ' . $e);
            return new Response(500, ['error' => 'Something went wrong on our side.'], $this->corsHeaders($request));
        }
    }

    /**
     * Every signed-in response carries the household's custom units (key, current name, active), so the front end can
     * word any amount without a second call, and a rename shows up on the next response. A parent gets every unit
     * (removed ones too); a kid gets only the units that kid uses, so they never see a unit they have nothing to do with.
     */
    private function withUnits(Response $response): array
    {
        $ctx = $this->auth->context;
        if ($ctx === null || $response->status >= 300 || $response->data === [] || array_is_list($response->data)) {
            return $response->data;
        }
        $units = $this->services->units->list($ctx['household_id'], true);
        if ($ctx['kid_id'] !== null) {
            $inUse = $this->services->currencies->inUse($ctx['kid_id']);
            $units = array_values(array_filter($units, fn ($u) => in_array($u['key'], $inUse, true)));
        }
        return $response->data + ['units' => array_map(fn ($u) => ['key' => $u['key'], 'name' => $u['name'], 'active' => $u['active']], $units)];
    }

    private function corsHeaders(Request $request): array
    {
        $origin = $request->header('origin');
        $allowed = $this->config->get('cors_allowed_origins', []);
        if ($origin !== null && is_array($allowed) && in_array($origin, $allowed, true)) {
            return [
                'Access-Control-Allow-Origin' => $origin,
                'Access-Control-Allow-Headers' => 'Authorization, Content-Type',
                'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, OPTIONS',
                'Vary' => 'Origin',
            ];
        }
        return [];
    }

    private function routes(): void
    {
        $args = [$this->pdo, $this->config, $this->clock, $this->auth];
        $account = new AccountController(...$args);
        $household = new HouseholdController(...$args);
        $password = new PasswordController(...$args, ...[$this->mailer]);
        $invites = new InviteController(...$args);
        $kids = new KidController(...$args);
        $kidAuth = new KidAuthController(...$args);
        $this->services = new Services($this->pdo, $this->clock);
        $sv = $this->services;
        $this->settler = $sv->settler;
        $choreCtl = new ChoreController(...$args, ...[$sv->chores, $sv->instances]);
        $dayCtl = new DayController(...$args, ...[$sv->instances, $sv->approvals, $sv->summary, $sv->crew]);
        $rulesCtl = new RulesController(...$args, ...[$sv->overrides]);
        $statusCtl = new StatusController(...$args);
        $goalCtl = new GoalController(...$args, ...[$sv]);
        $rewardCtl = new RewardController(...$args, ...[$sv]);
        $challengeCtl = new ChallengeController(...$args, ...[$sv]);
        $moneyCtl = new MoneyController(...$args, ...[$sv]);
        $unitCtl = new UnitController(...$args, ...[$sv]);
        $avatarCtl = new AvatarController(...$args, ...[$sv]);
        $r = $this->router;

        $r->add('POST', '/register', [$account, 'register']);
        $r->add('POST', '/login', [$account, 'login']);
        $r->add('POST', '/logout', [$account, 'logout']);
        $r->add('GET', '/me', [$account, 'me']);
        $r->add('POST', '/account/password', [$password, 'change']);
        $r->add('POST', '/password/forgot', [$password, 'forgot']);
        $r->add('POST', '/password/reset', [$password, 'reset']);

        $r->add('GET', '/household', [$household, 'show']);
        $r->add('PUT', '/household', [$household, 'update']);

        $r->add('GET', '/invites', [$invites, 'index']);
        $r->add('POST', '/invites', [$invites, 'create']);
        $r->add('DELETE', '/invites/{id}', [$invites, 'revoke']);
        $r->add('GET', '/invite/{token}', [$invites, 'preview']);
        $r->add('POST', '/invite/{token}/accept', [$invites, 'accept']);

        $r->add('GET', '/units', [$unitCtl, 'index']);
        $r->add('POST', '/units', [$unitCtl, 'create']);
        $r->add('PUT', '/units/{id}', [$unitCtl, 'rename']);
        $r->add('DELETE', '/units/{id}', [$unitCtl, 'remove']);

        $r->add('GET', '/kids', [$kids, 'index']);
        $r->add('POST', '/kids', [$kids, 'create']);
        $r->add('PUT', '/kids/{id}', [$kids, 'update']);
        $r->add('POST', '/kids/{id}/active', [$kids, 'setActive']);
        $r->add('POST', '/kids/{id}/pin', [$kids, 'setPin']);
        $r->add('POST', '/kids/{id}/link/reset', [$kids, 'resetLink']);
        $r->add('POST', '/kids/{id}/unlock', [$kids, 'unlock']);

        $r->add('GET', '/chores', [$choreCtl, 'index']);
        $r->add('POST', '/chores', [$choreCtl, 'create']);
        $r->add('PUT', '/chores/{id}', [$choreCtl, 'update']);
        $r->add('DELETE', '/chores/{id}', [$choreCtl, 'remove']);

        $r->add('GET', '/kids/{id}/today', [$dayCtl, 'parentKidToday']);
        $r->add('POST', '/instances/{id}/approve', [$dayCtl, 'approve']);
        $r->add('POST', '/instances/{id}/send-back', [$dayCtl, 'sendBack']);
        $r->add('POST', '/instances/{id}/mark-done', [$dayCtl, 'markDone']);
        $r->add('GET', '/approvals', [$dayCtl, 'approvals']);
        $r->add('GET', '/approvals/count', [$dayCtl, 'approvalCount']);

        $r->add('GET', '/clock', [$statusCtl, 'clock']);
        $r->add('GET', '/kids/{id}/history', [$rulesCtl, 'history']);
        $r->add('POST', '/kids/{id}/back-fill', [$rulesCtl, 'backFill']);
        $r->add('POST', '/kids/{id}/days/{date}/unlock', [$rulesCtl, 'unlockDay']);
        $r->add('POST', '/kids/{id}/days/{date}/forfeit', [$rulesCtl, 'forfeitDay']);
        $r->add('POST', '/kids/{id}/adjust', [$rulesCtl, 'adjust']);
        $r->add('POST', '/instances/{id}/undo-approval', [$rulesCtl, 'undoApproval']);
        $r->add('POST', '/instances/{id}/clear-late', [$rulesCtl, 'clearLate']);
        $r->add('POST', '/kid/days/{date}/ack', [$rulesCtl, 'ackNotice']);

        // Money (Phase 4): parent
        $r->add('GET', '/kids/{id}/money', [$moneyCtl, 'overview']);
        $r->add('GET', '/kids/{id}/buckets', [$moneyCtl, 'buckets']);
        $r->add('PUT', '/kids/{id}/buckets', [$moneyCtl, 'setBuckets']);
        $r->add('POST', '/kids/{id}/payout', [$moneyCtl, 'payout']);
        $r->add('POST', '/kids/{id}/savings-transfer', [$moneyCtl, 'savingsTransfer']);
        $r->add('POST', '/kids/{id}/giving', [$moneyCtl, 'givingGiven']);
        $r->add('GET', '/kids/{id}/activity', [$moneyCtl, 'activity']);
        $r->add('GET', '/kids/{id}/goals', [$goalCtl, 'index']);
        $r->add('POST', '/kids/{id}/goals', [$goalCtl, 'create']);
        $r->add('PUT', '/goals/{id}', [$goalCtl, 'update']);
        $r->add('POST', '/goals/{id}/approve', [$goalCtl, 'approve']);
        $r->add('POST', '/goals/{id}/deny', [$goalCtl, 'deny']);
        $r->add('POST', '/goals/{id}/approve-change', [$goalCtl, 'approveChange']);
        $r->add('POST', '/goals/{id}/deny-change', [$goalCtl, 'denyChange']);
        $r->add('POST', '/goals/{id}/used', [$goalCtl, 'used']);
        $r->add('POST', '/goals/{id}/cancel', [$goalCtl, 'cancel']);
        $r->add('GET', '/rewards', [$rewardCtl, 'index']);
        $r->add('POST', '/rewards', [$rewardCtl, 'create']);
        $r->add('PUT', '/rewards/{id}', [$rewardCtl, 'update']);
        $r->add('DELETE', '/rewards/{id}', [$rewardCtl, 'remove']);
        $r->add('POST', '/reward-requests/{id}/approve', [$rewardCtl, 'approve']);
        $r->add('POST', '/reward-requests/{id}/deny', [$rewardCtl, 'deny']);
        $r->add('POST', '/reward-requests/{id}/delivered', [$rewardCtl, 'delivered']);
        $r->add('GET', '/challenges', [$challengeCtl, 'index']);
        $r->add('POST', '/challenges', [$challengeCtl, 'create']);
        $r->add('DELETE', '/challenges/{id}', [$challengeCtl, 'remove']);
        $r->add('POST', '/challenge-periods/{id}/earned', [$challengeCtl, 'earned']);
        $r->add('POST', '/challenge-periods/{id}/missed', [$challengeCtl, 'missed']);
        $r->add('POST', '/challenge-periods/{id}/delivered', [$challengeCtl, 'delivered']);

        // Money (Phase 4): kid
        $r->add('GET', '/kid/summary', [$moneyCtl, 'kidSummary']);
        $r->add('GET', '/kid/activity', [$moneyCtl, 'kidActivity']);
        $r->add('GET', '/kid/goals', [$goalCtl, 'kidIndex']);
        $r->add('POST', '/kid/goals', [$goalCtl, 'kidCreate']);
        $r->add('PUT', '/kid/goals/{id}', [$goalCtl, 'kidEdit']);
        $r->add('POST', '/kid/goals/{id}/move', [$goalCtl, 'kidMove']);
        $r->add('POST', '/kid/goals/{id}/cancel', [$goalCtl, 'kidCancel']);
        $r->add('GET', '/kid/rewards', [$rewardCtl, 'kidIndex']);
        $r->add('POST', '/kid/rewards/{id}/request', [$rewardCtl, 'kidRequest']);
        $r->add('POST', '/kid/rewards/{id}/save', [$rewardCtl, 'kidSave']);
        $r->add('POST', '/kid/reward-requests/{id}/cancel', [$rewardCtl, 'kidCancel']);
        $r->add('GET', '/kid/challenges', [$challengeCtl, 'kidIndex']);

        // Avatar and shop (Phase 6)
        $r->add('GET', '/avatar/catalog', [$avatarCtl, 'catalog']);
        $r->add('GET', '/kid/avatar', [$avatarCtl, 'show']);
        $r->add('PUT', '/kid/avatar/look', [$avatarCtl, 'saveLook']);
        $r->add('POST', '/kid/avatar/buy', [$avatarCtl, 'buy']);
        $r->add('POST', '/kid/avatar/seen', [$avatarCtl, 'seen']);
        $r->add('GET', '/kids/{id}/avatar', [$avatarCtl, 'overview']);
        $r->add('POST', '/kids/{id}/avatar/points', [$avatarCtl, 'adjustPoints']);
        $r->add('POST', '/kids/{id}/avatar/days', [$avatarCtl, 'adjustDays']);
        $r->add('POST', '/kids/{id}/avatar/purchases/{purchase}/refund', [$avatarCtl, 'refund']);

        $r->add('GET', '/kid/today', [$dayCtl, 'kidToday']);
        $r->add('POST', '/kid/instances/{id}/done', [$dayCtl, 'kidDone']);
        $r->add('POST', '/kid/instances/{id}/undo', [$dayCtl, 'kidUndo']);

        $r->add('GET', '/kid/link/{token}', [$kidAuth, 'preview']);
        $r->add('POST', '/kid/login', [$kidAuth, 'login']);
        $r->add('GET', '/kid/me', [$kidAuth, 'me']);
        $r->add('POST', '/kid/logout', [$kidAuth, 'logout']);
    }
}
