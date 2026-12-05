<?php

use App\Contracts\Core\VersionInfo;
use App\Http\Controllers\Admin\AdminShellController;
use App\Http\Controllers\Content\PublicContentController;
use App\Http\Controllers\Identity\AuthenticationController;
use App\Http\Controllers\Identity\OwnershipController;
use Illuminate\Support\Facades\Route;

Route::get('/', function (VersionInfo $version) {
    return view('welcome', ['cms' => $version->details()]);
});

Route::get('/posts/{slug}', [PublicContentController::class, 'post'])->where('slug', '[^/]+');
Route::get('/pages/{slug}', [PublicContentController::class, 'page'])->where('slug', '[^/]+');

Route::get('/login', fn () => view('auth.login'))->name('login');

Route::get('/admin', AdminShellController::class)
    ->middleware(['auth:web', 'active.user'])
    ->name('admin.shell');

Route::prefix('auth')->middleware('maintenance.write')->group(function (): void {
    Route::post('/login', [AuthenticationController::class, 'login']);
    Route::post('/2fa/verify', [AuthenticationController::class, 'verifyTwoFactor'])->middleware('throttle:login');
    Route::post('/password/forgot', [AuthenticationController::class, 'forgotPassword'])->middleware('throttle:login');
    Route::post('/password/reset', [AuthenticationController::class, 'resetPassword'])->middleware('throttle:login');

    Route::middleware(['auth:web', 'active.user'])->group(function (): void {
        Route::post('/logout', [AuthenticationController::class, 'logout']);
        Route::get('/me', [AuthenticationController::class, 'me']);
        Route::post('/confirm-password', [AuthenticationController::class, 'confirmPassword']);
        Route::middleware('recent.auth')->group(function (): void {
            Route::post('/password/change', [AuthenticationController::class, 'changePassword']);
            Route::post('/2fa/setup', [AuthenticationController::class, 'setupTwoFactor']);
            Route::post('/2fa/enable', [AuthenticationController::class, 'enableTwoFactor']);
            Route::post('/2fa/disable', [AuthenticationController::class, 'disableTwoFactor']);
            Route::post('/ownership/transfer', [OwnershipController::class, 'transfer'])->middleware('owner');
        });
        Route::get('/sessions', [AuthenticationController::class, 'sessions']);
        Route::delete('/sessions/{sessionId}', [AuthenticationController::class, 'revokeSession']);
    });
});
