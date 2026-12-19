<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Attempting;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;

require_once __DIR__.'/BrowserHostTestCase.php';
require_once __DIR__.'/Fixtures/BrowserFixture.php';

final class SessionRoutesTest extends BrowserHostTestCase
{
    public function test_login_uses_native_csrf_validation_guest_middleware_and_throttling(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $app['config']->set('identity-ui.login_attempts_per_minute', 1);
            self::assertSame(200, $browser->request('/login')->getStatusCode());
            self::assertSame(405, $browser->request('/logout')->getStatusCode());
            self::assertSame(419, $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS)->getStatusCode());
            $invalid = $browser->request('/login', 'POST', ['email' => 'invalid', 'password' => 'private'], csrf: true);
            self::assertSame(302, $invalid->getStatusCode());
            self::assertSame('http://localhost/login', $invalid->headers->get('Location'));
            self::assertNotNull($app['session.store']->get('errors')->first('email'));
            self::assertNull($app['session.store']->getOldInput('password'));

            $limited = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            self::assertSame(429, $limited->getStatusCode());
            self::assertStringContainsString('Too many sign-in attempts', $limited->getContent());
        }, BrowserFixture::configure(...));
    }

    public function test_selected_guard_uses_only_host_configured_credentials_and_remember_setting(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            foreach (['email' => 'member@example.test', 'username' => 'member', 'mobile' => '+441234567890'] as $field => $value) {
                $app['config']->set([
                    'identity-ui.login_field' => $field,
                    'identity-ui.remember_me' => $field === 'email',
                ]);
                $browser->request('/login');
                $app['events']->listen(Attempting::class, static function ($event) use ($field, $value): void {
                    self::assertSame('browser', $event->guard);
                    self::assertSame([$field => $value, 'password' => BrowserFixture::CREDENTIALS['password']], $event->credentials);
                    self::assertSame($field === 'email', $event->remember);
                });
                $login = $browser->request('/login', 'POST', [
                    $field => $value, 'password' => BrowserFixture::CREDENTIALS['password'],
                    'id' => 999, 'remember' => '1',
                ], csrf: true);
                $app['events']->forget(Attempting::class);
                self::assertSame($field === 'email' ? '/admin' : '/protected', $login->headers->get('Location'));
                self::assertNull($app->make(PrincipalContext::class)->principal());
                self::assertSame('verified:21', $browser->request('/protected')->getContent());
                self::assertSame(302, $browser->request('/login')->getStatusCode());
                self::assertSame('/login', $browser->request('/logout', 'POST', csrf: true)->headers->get('Location'));
                self::assertSame(302, $browser->request('/protected')->getStatusCode());
                self::assertNull($app->make(PrincipalContext::class)->principal());
            }
        }, BrowserFixture::configure(...));
    }
}
