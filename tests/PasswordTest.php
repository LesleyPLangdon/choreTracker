<?php
declare(strict_types=1);

namespace Tests;

use App\App;
use App\Config;
use App\Mail\Mailer;

/** Changing a password, and the emailed "forgot password" link. */
final class PasswordTest extends ApiTestCase
{
    /** @var list<array{to:string, body:string}> */
    public array $sent = [];
    private string $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $mailer = new class($this) implements Mailer {
            public function __construct(private PasswordTest $test) {}

            public function send(string $to, string $subject, string $body): bool
            {
                $this->test->sent[] = ['to' => $to, 'body' => $body];
                return true;
            }
        };
        $config = test_config();
        $values = ['app_url' => 'https://firstmate.example/'];
        foreach (['db', 'is_test_site'] as $key) {
            $values[$key] = $config->get($key);
        }
        $this->app = new App($this->pdo, new Config($values), $this->clock, $mailer);
        [$this->parent] = $this->registerParent();
    }

    private function signIn(string $password): int
    {
        return $this->call('POST', '/login', ['email' => 'mom@example.com', 'password' => $password])[0];
    }

    private function forgot(string $email = 'mom@example.com'): array
    {
        return $this->call('POST', '/password/forgot', ['email' => $email]);
    }

    private function emailedToken(): string
    {
        $this->assertSame(1, preg_match('~https://firstmate\.example/#/reset/(\S+)~', end($this->sent)['body'], $m));
        return $m[1];
    }

    private function reset(string $token, string $password = 'a-brand-new-password'): int
    {
        return $this->call('POST', '/password/reset', ['token' => $token, 'password' => $password])[0];
    }

    public function testChangingNeedsTheCurrentPasswordAndSignsOutOtherDevices(): void
    {
        [, $other] = $this->call('POST', '/login', ['email' => 'mom@example.com', 'password' => 'Correct-Horse-42']);
        $change = fn (string $current, string $new) => $this->call('POST', '/account/password', ['current_password' => $current, 'new_password' => $new], $this->parent)[0];
        $this->assertSame(403, $change('wrong-password', 'a-brand-new-password'));
        $this->assertSame(422, $change('Correct-Horse-42', 'short'));
        $this->assertSame(200, $change('Correct-Horse-42', 'a-brand-new-password'));
        $this->assertSame(200, $this->call('GET', '/me', [], $this->parent)[0], 'this device stays signed in');
        $this->assertSame(401, $this->call('GET', '/me', [], $other['token'])[0]);
        $this->assertSame([401, 200], [$this->signIn('Correct-Horse-42'), $this->signIn('a-brand-new-password')]);
    }

    public function testAResetLinkWorksOnce(): void
    {
        $this->assertSame(200, $this->forgot('MOM@example.com')[0]);
        $token = $this->emailedToken();
        $this->assertSame(422, $this->reset($token, 'short'));
        $this->assertSame(200, $this->reset($token));
        $this->assertSame(410, $this->reset($token));
        $this->assertSame(401, $this->call('GET', '/me', [], $this->parent)[0], 'signed out everywhere');
        $this->assertSame(200, $this->signIn('a-brand-new-password'));
    }

    public function testLinksExpireAndOlderOnesDieWithTheFirstUse(): void
    {
        $this->forgot();
        $old = $this->emailedToken();
        $this->clock->set('2026-12-01 16:00:01');
        $this->assertSame(410, $this->reset($old));
        $this->forgot();
        $first = $this->emailedToken();
        $this->forgot();
        $this->assertSame(200, $this->reset($this->emailedToken()));
        $this->assertSame(410, $this->reset($first));
    }

    public function testUnknownEmailsGetTheSameAnswerAndAskingIsLimited(): void
    {
        $this->assertSame($this->forgot('nobody@example.com'), $this->forgot());
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(200, $this->forgot()[0]);
        }
        $this->assertCount(3, $this->sent);
    }

    public function testNoSendingAddressMeansNoEmail(): void
    {
        $this->app = new App($this->pdo, test_config(), $this->clock);
        $this->assertSame(503, $this->forgot()[0]);
    }
}
