<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use VnrLabs\Beehive\IdentityUi\Http\SessionController;
use VnrLabs\Beehive\PlatformFoundation\Http\Middleware\ScopePrincipal;

$guard = config('identity-ui.guard');
Route::middleware(['web', ScopePrincipal::class])->group(static function () use ($guard): void {
    Route::middleware('guest:'.$guard)->group(static function (): void {
        Route::get('/login', [SessionController::class, 'create'])->name('login');
        Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:identity-ui.login')->name('identity-ui.login.store');
    });
    Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth:'.$guard)->name('logout');
});
