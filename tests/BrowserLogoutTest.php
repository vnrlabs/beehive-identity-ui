<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;

require_once __DIR__.'/BrowserHostTestCase.php';
require_once __DIR__.'/Fixtures/BrowserFixture.php';

final class BrowserLogoutTest extends BrowserHostTestCase
{
    public function test_shell_navigation_switches_from_login_to_csrf_protected_logout(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $app['router']->get('/navigation', static fn () => Blade::render(<<<'BLADE'
                @extends('ui-shell::layouts.public')
                @section('header')
                    <x-identity-ui::auth-navigation />
                @endsection
                BLADE))->middleware('web');
            $app['translator']->addLines([
                'auth.sign_in' => 'Se connecter', 'auth.sign_out' => 'Se déconnecter', 'auth.signed_out' => 'Vous êtes déconnecté.',
            ], 'fr', 'identity-ui');
            $app->setLocale('fr');

            $guest = $browser->request('/navigation')->getContent();
            self::assertStringContainsString('href="http://localhost/login"', $guest);
            self::assertStringContainsString('Se connecter', $guest);
            self::assertStringNotContainsString('/logout', $guest);
            $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            $signedIn = $browser->request('/navigation')->getContent();
            self::assertStringContainsString('<form method="post" action="http://localhost/logout"', $signedIn);
            self::assertStringContainsString('name="_token"', $signedIn);
            self::assertStringContainsString('Se déconnecter', $signedIn);
            self::assertStringNotContainsString('href="http://localhost/logout"', $signedIn);

            self::assertSame('/login', $browser->request('/logout', 'POST', csrf: true)->headers->get('Location'));
            self::assertStringContainsString('Vous êtes déconnecté.', $browser->request('/login')->getContent());
        }, BrowserFixture::configure(...));
    }

    public function test_forged_logout_preserves_authentication_and_valid_logout_rotates_session_and_clears_principal(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $app['config']->set('identity-ui.redirect_after_logout', '/home');
            $browser->request('/login');
            $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            $session = $app['session.store'];
            $id = $session->getId();
            $token = $session->token();

            self::assertSame(419, $browser->request('/logout', 'POST', ['_token' => 'unverified'])->getStatusCode());
            self::assertSame('verified:21', $browser->request('/protected')->getContent());
            self::assertSame($id, $session->getId());

            $logout = $browser->request('/logout', 'POST', csrf: true);
            self::assertSame(302, $logout->getStatusCode());
            self::assertSame('/home', $logout->headers->get('Location'));
            self::assertNotSame($id, $session->getId());
            self::assertNotSame($token, $session->token());
            self::assertNull($app->make(PrincipalContext::class)->principal());
            self::assertSame(302, $browser->request('/protected')->getStatusCode());
        }, BrowserFixture::configure(...));
    }
}
