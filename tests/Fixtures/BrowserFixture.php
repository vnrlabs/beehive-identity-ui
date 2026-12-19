<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VnrLabs\Beehive\Identity\Http\Middleware\PublishPrincipal;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformFoundation\Http\Middleware\ScopePrincipal;

final class BrowserFixture
{
    public const array CREDENTIALS = ['email' => 'member@example.test', 'password' => 'fixture-password'];

    private array $cookies = [];

    public function __construct(public readonly Application $app)
    {
        $db = $app['db']->connection();
        $db->getSchemaBuilder()->create('host_accounts', static function ($table): void {
            $table->id();
            $table->string('email');
            $table->string('username');
            $table->string('mobile');
            $table->string('password');
            $table->rememberToken();
        });
        $db->table('host_accounts')->insert([
            'id' => 21,
            'email' => self::CREDENTIALS['email'],
            'username' => 'member',
            'mobile' => '+441234567890',
            'password' => $app['hash']->make(self::CREDENTIALS['password']),
        ]);
        $app['router']->get('/protected', static fn (PrincipalContext $context) => response('verified:'.$context->principal()->subject))
            ->middleware(['web', ScopePrincipal::class, 'auth:browser', PublishPrincipal::class.':browser'])->name('fixture.protected');
        $app['router']->get('/home', static fn () => 'home')->name('home');
        $app['router']->getRoutes()->refreshNameLookups();
    }

    public static function configure(Application $app): void
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('b', 32)),
            'app.url' => 'http://localhost',
            'auth.guards.browser' => ['driver' => 'session', 'provider' => 'host'],
            'auth.providers.host' => ['driver' => 'database', 'table' => 'host_accounts'],
            'auth.timebox_duration' => 0,
            'cache.default' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'hashing.bcrypt.rounds' => 4,
            'identity-ui.guard' => 'browser',
            'session.driver' => 'array',
        ]);
    }

    public function request(string $path, string $method = 'GET', array $data = [], bool $csrf = false): Response
    {
        $this->app['auth']->forgetGuards();
        $this->app['cookie']->flushQueuedCookies();
        if ($csrf) {
            $data['_token'] = $this->app['session.store']->token();
        }
        $request = Request::create('http://localhost'.$path, $method, $data, $this->cookies);
        $kernel = $this->app->make(Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }
}
