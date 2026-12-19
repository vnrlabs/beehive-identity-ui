<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\IdentityUi;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityUiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/identity-ui.php', 'identity-ui');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'identity-ui');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'identity-ui');
        RateLimiter::for('identity-ui.login', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('identity-ui.login_attempts_per_minute')),
        )->by($request->ip())->response(static fn (Request $request, array $headers) => response(
            __('identity-ui::auth.throttled'), 429, $headers,
        )));
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
