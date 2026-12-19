<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformFoundation\Exceptions\ProblemMappingRegistry;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;
use VnrLabs\Beehive\UiShell\UiSection;

require_once __DIR__.'/BrowserHostTestCase.php';
require_once __DIR__.'/Fixtures/BrowserFixture.php';

final class BrowserLoginTest extends BrowserHostTestCase
{
    public function test_login_prefers_a_native_intended_url_and_falls_back_on_unsafe_targets(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $app['config']->set(['identity-ui.redirect_after_login' => '/home', 'identity-ui.login_attempts_per_minute' => 20]);
            $app['router']->get('/fixture/intended', static function (Request $request) {
                $request->session()->put('url.intended', $request->query('target'));

                return response()->noContent();
            })->middleware('web');

            $browser->request('/protected?tab=one');
            $login = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            self::assertSame('/protected?tab=one', $login->headers->get('Location'));
            self::assertSame('verified:21', $browser->request('/protected')->getContent());
            $browser->request('/logout', 'POST', csrf: true);

            foreach (['https://elsewhere.test/private', '//elsewhere.test', '/%2Felsewhere.test', 'http://localhost:8001/private', '/%5Celsewhere.test'] as $unsafe) {
                $browser->request('/fixture/intended?'.http_build_query(['target' => $unsafe]));
                $result = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
                self::assertSame('/home', $result->headers->get('Location'));
                $browser->request('/logout', 'POST', csrf: true);
            }

            $browser->request('/login');
            $app['config']->set('identity-ui.redirect_after_login', '//elsewhere.test');
            $result = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS + ['redirect' => 'https://elsewhere.test'], csrf: true);
            self::assertSame('/admin', $result->headers->get('Location'));
        }, BrowserFixture::configure(...));
    }

    public function test_bad_credentials_and_host_denial_show_the_same_localized_error_without_secrets(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $app['translator']->addLines(['errors.authentication_rejected' => 'Connexion refusée.'], 'fr', 'identity');
            $app->setLocale('fr');

            $browser->request('/login');
            $bad = $browser->request('/login', 'POST', array_replace(BrowserFixture::CREDENTIALS, ['password' => 'wrong-password']), csrf: true);
            self::assertSame(302, $bad->getStatusCode());
            $rejected = $browser->request('/login')->getContent();
            $app['config']->set('identity-ui.login_policy', DenyBrowserLogin::class);
            $denied = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            self::assertSame(302, $denied->getStatusCode());
            $policy = $browser->request('/login')->getContent();

            self::assertStringContainsString('Connexion refusée.', $rejected);
            self::assertStringContainsString('Connexion refusée.', $policy);
            self::assertStringNotContainsString('wrong-password', $rejected);
            self::assertStringNotContainsString(BrowserFixture::CREDENTIALS['password'], $policy);
            self::assertSame(302, $browser->request('/protected')->getStatusCode());
            self::assertNull($app->make(PrincipalContext::class)->principal());
        }, BrowserFixture::configure(...));
    }

    public function test_verified_restriction_reaches_the_host_renderer_without_signing_in(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $code = 'fixture.login.held';
            $app['config']->set('app.debug', false);
            $app['config']->set('identity-ui.login_policy', DenyBrowserLogin::class);
            $app->instance(DenyBrowserLogin::class, new DenyBrowserLogin($code));
            $registry = $app->make(ProblemMappingRegistry::class);
            $registry->registerRestriction($code, 'fixture::auth.held');
            $app['translator']->addLines(['auth.held' => 'Sign-in is on hold.'], 'en', 'fixture');
            $app['router']->get('/sign-in-help', static fn () => __('fixture::auth.held'))
                ->middleware('web')->name('fixture.sign-in-help');
            $app['router']->getRoutes()->refreshNameLookups();
            $app->make(ExceptionHandler::class)->renderable(
                static function (Throwable $failure, Request $request) use ($registry, $code) {
                    if ($request->isMethod('POST') && $request->routeIs('identity-ui.login.store')
                        && $registry->restrictionFor($failure)?->code === $code) {
                        return redirect()->route('fixture.sign-in-help');
                    }

                    return null;
                },
            );

            $browser->request('/protected');
            $login = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS + [
                'remember' => '1', 'redirect' => 'https://elsewhere.test',
            ], csrf: true);
            self::assertSame(302, $login->getStatusCode());
            self::assertSame('http://localhost/sign-in-help', $login->headers->get('Location'));
            self::assertNotContains($app['auth']->guard('browser')->getRecallerName(), array_map(
                static fn ($cookie) => $cookie->getName(),
                $login->headers->getCookies(),
            ));
            self::assertNull($app['session.store']->getOldInput('password'));
            self::assertSame('Sign-in is on hold.', $browser->request('/sign-in-help')->getContent());
            self::assertSame(200, $browser->request('/login')->getStatusCode());
            self::assertSame(302, $browser->request('/protected')->getStatusCode());
            self::assertNull($app['db']->table('host_accounts')->where('id', 21)->value('remember_token'));
            self::assertNull($app['session.store']->getOldInput('password'));
            self::assertNull($app->make(PrincipalContext::class)->principal());

            $invalid = $browser->request('/login', 'POST', array_replace(BrowserFixture::CREDENTIALS, ['password' => 'wrong-password']), csrf: true);
            self::assertSame('http://localhost/login', $invalid->headers->get('Location'));
            $app->instance(DenyBrowserLogin::class, new DenyBrowserLogin('fixture.login.unregistered'));
            $unknown = $browser->request('/login', 'POST', BrowserFixture::CREDENTIALS, csrf: true);
            self::assertSame('http://localhost/login', $unknown->headers->get('Location'));
            self::assertNull($app['session.store']->getOldInput('password'));
            self::assertStringNotContainsString('fixture.login.unregistered', $browser->request('/login')->getContent());
        }, BrowserFixture::configure(...));
    }

    public function test_localized_accessible_form_renders_only_approved_login_slots_and_input_fields(): void
    {
        $this->inHost(function (Application $app): void {
            $browser = new BrowserFixture($app);
            $app['view']->addNamespace('fixture', __DIR__.'/Fixtures/views');
            $app['translator']->addLines(['auth.mobile' => 'Téléphone'], 'fr', 'fixture');
            $app['translator']->addLines(['auth.sign_in' => 'Se connecter'], 'fr', 'identity-ui');
            $app['config']->set(['identity-ui.login_field' => 'mobile', 'identity-ui.login_label' => 'fixture::auth.mobile']);
            $app->setLocale('fr');

            $hooks = new LoginSlotFixture;
            $app->instance(HookDispatcher::class, $hooks);
            $html = $browser->request('/login')->getContent();
            self::assertStringContainsString('data-ui-shell-area="public"', $html);
            self::assertStringContainsString('for="login-identifier">Téléphone</label>', $html);
            self::assertStringContainsString('name="mobile" type="tel"', $html);
            self::assertStringContainsString('name="password" type="password" required', $html);
            self::assertStringContainsString('name="remember" value="1"', $html);
            self::assertStringNotContainsString('checked', $html);
            self::assertLessThan(strpos($html, '<form'), strpos($html, 'before_slot'));
            self::assertLessThan(strpos($html, 'actions_slot'), strpos($html, '</button>'));
            self::assertLessThan(strpos($html, '</form>'), strpos($html, 'actions_slot'));
            self::assertLessThan(strpos($html, 'after_slot'), strpos($html, '</form>'));
            self::assertSame([
                ['identity-ui.login.before', [], null, null],
                ['identity-ui.login.actions', [], null, null],
                ['identity-ui.login.after', [], null, null],
            ], $hooks->calls);
            self::assertSame([], $hooks->actions);

            $app['config']->set('identity-ui.remember_me', false);
            $app->forgetInstance(HookDispatcher::class);
            $empty = $browser->request('/login')->getContent();
            self::assertStringContainsString('Se connecter', $empty);
            self::assertStringNotContainsString('name="remember"', $empty);
            self::assertStringNotContainsString('_slot', $empty);
        }, BrowserFixture::configure(...));
    }
}

final class DenyBrowserLogin
{
    public function __construct(private readonly ?string $code = null) {}

    public function __invoke(Authenticatable $identity, SessionGuard $guard): Response
    {
        return Response::deny(null, $this->code);
    }
}

final class LoginSlotFixture implements HookDispatcher
{
    public array $calls = [];

    public array $actions = [];

    public function doAction(string $name, ?HookArguments $arguments = null, ?HookContext $context = null): void
    {
        $this->actions[] = $name;
    }

    public function applyFilters(string $name, mixed $value, ?HookArguments $arguments = null, ?HookContext $context = null): mixed
    {
        $this->calls[] = [$name, $value, $arguments, $context];
        $label = substr($name, strlen('identity-ui.login.')).'_slot';

        return [new UiSection('fixture::section', ['label' => $label])];
    }
}
