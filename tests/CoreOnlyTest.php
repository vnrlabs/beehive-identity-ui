<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\Group;
use VnrLabs\Beehive\Identity\SessionAuthenticationService;

require_once __DIR__.'/BrowserHostTestCase.php';

#[Group('core-only')]
final class CoreOnlyTest extends BrowserHostTestCase
{
    public function test_identity_core_boots_without_browser_routes_or_views(): void
    {
        $this->inHost(function (Application $app): void {
            self::assertFalse(InstalledVersions::isInstalled('vnrlabs/identity-ui'));
            self::assertFalse(InstalledVersions::isInstalled('vnrlabs/ui-shell'));
            self::assertInstanceOf(SessionAuthenticationService::class, $app->make(SessionAuthenticationService::class));
            self::assertNull($app['router']->getRoutes()->getByName('login'));
            self::assertFalse($app['view']->exists('identity-ui::login'));
        });
    }
}
