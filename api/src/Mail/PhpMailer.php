<?php
declare(strict_types=1);

namespace App\Mail;

/** Sends through the server's own mail (PHP's mail()), from the address in config.php (`mail_from`). */
final class PhpMailer implements Mailer
{
    public function __construct(private string $from) {}

    public function send(string $to, string $subject, string $body): bool
    {
        $headers = ['From' => "First Mate <{$this->from}>", 'Content-Type' => 'text/plain; charset=UTF-8'];
        return mail($to, $subject, $body, $headers, '-f' . $this->from);
    }
}
