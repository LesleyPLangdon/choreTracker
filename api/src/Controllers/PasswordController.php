<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Clock;
use App\Config;
use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Mail\Mailer;
use App\Support\Tokens;
use App\Support\Validate;
use PDO;

/** Parent passwords: change it while signed in, or get an emailed link if it's forgotten. */
final class PasswordController extends BaseController
{
    private const LINKS_PER_HOUR = 3;

    public function __construct(PDO $pdo, Config $config, Clock $clock, Auth $auth, private ?Mailer $mailer)
    {
        parent::__construct($pdo, $config, $clock, $auth);
    }

    public function change(Request $r): Response
    {
        $ctx = $this->parent($r);
        $new = Validate::password((string) $r->input('new_password', ''));
        $stmt = $this->pdo->prepare('SELECT password_hash FROM parents WHERE id = ?');
        $stmt->execute([$ctx['parent_id']]);
        if (!password_verify((string) $r->input('current_password', ''), (string) $stmt->fetchColumn())) {
            throw new ApiException(403, "That isn't your current password."); // not 401: that would sign them out
        }
        $this->inTransaction(fn () => $this->setPassword($ctx['parent_id'], $new, $ctx['token_id']));
        return new Response(200, ['ok' => true]);
    }

    /** Always answers the same way, so nobody can use it to find out which emails have accounts. */
    public function forgot(Request $r): Response
    {
        $site = rtrim((string) $this->config->get('app_url', ''), '/');
        if ($this->mailer === null || $site === '') {
            throw new ApiException(503, "Password emails aren't set up on this site yet.");
        }
        $email = strtolower($r->str('email'));
        $stmt = $this->pdo->prepare('SELECT id FROM parents WHERE email = ?');
        $stmt->execute([$email]);
        $parentId = (int) $stmt->fetchColumn();
        if ($parentId > 0) {
            $recent = $this->pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE parent_id = ? AND created_at > ?');
            $recent->execute([$parentId, $this->clock->in('-1 hour')]);
            if ((int) $recent->fetchColumn() < self::LINKS_PER_HOUR) {
                $token = Tokens::generate('pr_');
                $this->pdo->prepare('INSERT INTO password_resets (parent_id, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?)')
                    ->execute([$parentId, Tokens::hash($token), $this->clock->nowSql(), $this->clock->in('+1 hour')]);
                // The link is built from config.php, never from the request, so it can't be pointed somewhere else.
                $sent = $this->mailer->send($email, 'Set a new password', "Someone asked to reset your password.\n\n"
                    . "Open this link to choose a new one. It works once, for one hour:\n$site/#/reset/$token\n\n"
                    . "If that wasn't you, ignore this email. Your password has not changed.\n");
                if (!$sent) {
                    error_log('Chore Tracker: a password email could not be sent.');
                }
            }
        }
        return new Response(200, ['ok' => true]);
    }

    public function reset(Request $r): Response
    {
        $new = Validate::password((string) $r->input('password', ''));
        $hash = Tokens::hash($r->str('token'));
        $this->inTransaction(function () use ($hash, $new) {
            $stmt = $this->pdo->prepare('SELECT parent_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ? FOR UPDATE');
            $stmt->execute([$hash, $this->clock->nowSql()]);
            $parentId = (int) $stmt->fetchColumn();
            if ($parentId === 0) {
                throw new ApiException(410, 'That link has expired or was already used. Ask for a new one.');
            }
            $this->setPassword($parentId, $new, null);
        });
        return new Response(200, ['ok' => true]);
    }

    /** Saves the password, signs the parent out everywhere else, and cancels any links still out there. */
    private function setPassword(int $parentId, string $password, ?int $keepTokenId): void
    {
        $this->pdo->prepare('UPDATE parents SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $parentId]);
        $this->pdo->prepare('UPDATE auth_tokens SET revoked = 1 WHERE parent_id = ? AND id <> ?')->execute([$parentId, $keepTokenId ?? 0]);
        $this->pdo->prepare('UPDATE password_resets SET used_at = ? WHERE parent_id = ? AND used_at IS NULL')->execute([$this->clock->nowSql(), $parentId]);
    }
}
