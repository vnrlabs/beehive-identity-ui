<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;

require_once __DIR__.'/BrowserHostTestCase.php';
require_once __DIR__.'/Fixtures/BrowserFixture.php';

final class StandaloneBrowserTest extends BrowserHostTestCase
{
    public function test_clean_browser_flow_keeps_scope_safe_and_identity_owns_lifecycle_actions(): void
    {
        $this->inHost(function (Application $app): void {
            self::assertFalse(InstalledVersions::isInstalled('laravel/sanctum'));
            self::assertFalse(InstalledVersions::isInstalled('vnrlabs/identity-api'));
            self::assertFalse(InstalledVersions::isInstalled('vnrlabs/user-management'));
            $dispatcher = new BrowserDispatchRecorder;
            $app->instance(HookDispatcher::class, $dispatcher);
            $browser = new BrowserFixture($app);

            $guest = $browser->request('/protected');
            self::assertSame(302, $guest->getStatusCode());
            self::assertStringEndsWith('/login', $guest->headers->get('Location'));

            $login = $browser->request('/login');
            self::assertSame(200, $login->getStatusCode());
            self::assertStringContainsString('data-ui-shell-area="public"', $login->getContent());
            self::assertSame([], $dispatcher->actions);
            self::assertSame([
                ['identity-ui.login.before', [], null, null],
                ['identity-ui.login.actions', [], null, null],
                ['identity-ui.login.after', [], null, null],
            ], $dispatcher->filters);

            $failure = $browser->request('/login', 'POST', array_replace(BrowserFixture::CREDENTIALS, ['password' => 'wrong']), csrf: true);
            self::assertSame(302, $failure->getStatusCode());
            self::assertSame(['identity.login.before', 'identity.login.failed'], array_column($dispatcher->actions, 0));
            $error = $browser->request('/login');
            self::assertStringContainsString('Sign-in failed.', $error->getContent());
            self::assertStringNotContainsString('wrong', $error->getContent());

            $accepted = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            self::assertSame('/protected', $accepted->headers->get('Location'));
            self::assertSame('verified:21', $browser->request('/protected')->getContent());
            self::assertNull($app->make(PrincipalContext::class)->principal());

            self::assertSame('/login', $browser->request('/logout', 'POST', csrf: true)->headers->get('Location'));
            self::assertSame(302, $browser->request('/protected')->getStatusCode());
            self::assertNull($app->make(PrincipalContext::class)->principal());
            self::assertSame([
                'identity.login.before', 'identity.login.failed', 'identity.login.before', 'identity.login.after',
                'identity.logout.before', 'identity.logout.after',
            ], array_column($dispatcher->actions, 0));
            self::assertSame(['guardName' => 'browser', 'failureCode' => 'identity.authentication_rejected'], $dispatcher->actions[1][1]);
            self::assertSame('21', $dispatcher->actions[3][1]['principal']->subject);
            self::assertStringNotContainsString(BrowserFixture::CREDENTIALS['password'], serialize($dispatcher->actions));
        }, BrowserFixture::configure(...));
    }
}

final class BrowserDispatchRecorder implements HookDispatcher
{
    public array $actions = [];

    public array $filters = [];

    public function doAction(string $name, ?HookArguments $arguments = null, ?HookContext $context = null): void
    {
        $this->actions[] = [$name, $arguments?->all()];
    }

    public function applyFilters(string $name, mixed $value, ?HookArguments $arguments = null, ?HookContext $context = null): mixed
    {
        $this->filters[] = [$name, $value, $arguments, $context];

        return $value;
    }
}
