<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\IdentityUi\IdentityUiServiceProvider;

require_once __DIR__.'/BrowserHostTestCase.php';

final class PackageInstallTest extends BrowserHostTestCase
{
    public function test_browser_package_discovers_its_catalog_and_views_in_an_independent_host(): void
    {
        $this->inHost(function (Application $app): void {
            $packages = array_values(array_filter(InstalledVersions::getInstalledPackages(), static fn (string $name): bool => str_starts_with($name, 'vnrlabs/')));
            sort($packages);
            self::assertSame(['vnrlabs/identity', 'vnrlabs/identity-ui', 'vnrlabs/platform-contracts', 'vnrlabs/platform-foundation', 'vnrlabs/platform-hook-contracts', 'vnrlabs/ui-shell'], $packages);
            self::assertFalse(InstalledVersions::isInstalled('laravel/sanctum'));
            self::assertCount(1, $app->getProviders(IdentityUiServiceProvider::class));
            self::assertStringContainsString('Sign in', $app['view']->make('identity-ui::components.login-heading')->render());
            self::assertSame('email', $app['config']->get('identity-ui.login_field'));
            self::assertSame([], $app['migrator']->paths());
        });
    }
}
