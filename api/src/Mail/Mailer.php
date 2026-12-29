<?php
declare(strict_types=1);

namespace App\Mail;

/** Sends one plain-text email. The app uses PhpMailer; tests use their own. */
interface Mailer
{
    public function send(string $to, string $subject, string $body): bool;
}
