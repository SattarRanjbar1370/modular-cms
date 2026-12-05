<?php

use App\Contracts\Core\VersionInfo;
use App\Http\Controllers\Admin\AdminShellController;
use App\Http\Controllers\Admin\IdentityManagementController;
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

Route::prefix('admin/identity')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/users', [IdentityManagementController::class, 'users'])->middleware('permission:users.view');
    Route::post('/users', [IdentityManagementController::class, 'createUser'])->middleware('permission:users.create');
    Route::post('/users/{user}/suspend', [IdentityManagementController::class, 'userAction'])->defaults('action', 'suspend')->middleware('permission:users.suspend');
    Route::post('/users/{user}/activate', [IdentityManagementController::class, 'userAction'])->defaults('action', 'activate')->middleware('permission:users.update');
    Route::post('/users/{user}/disable', [IdentityManagementController::class, 'userAction'])->defaults('action', 'disable')->middleware('permission:users.delete');
    Route::get('/users/{user}/sessions', [IdentityManagementController::class, 'sessions'])->middleware('permission:sessions.view');
    Route::delete('/users/{user}/sessions/{sessionId}', [IdentityManagementController::class, 'revokeSession'])->middleware('permission:sessions.revoke');
    Route::get('/agents', [IdentityManagementController::class, 'agents'])->middleware('permission:agents.view');
    Route::post('/agents', [IdentityManagementController::class, 'createAgent'])->middleware('permission:agents.create');
    Route::post('/agents/{agent}/suspend', [IdentityManagementController::class, 'agentAction'])->defaults('action', 'suspend')->middleware('permission:agents.suspend');
    Route::post('/agents/{agent}/activate', [IdentityManagementController::class, 'agentAction'])->defaults('action', 'activate')->middleware('permission:agents.update');
    Route::get('/access', [IdentityManagementController::class, 'accessCatalog'])->middleware('permission:roles.view');
    Route::post('/roles', [IdentityManagementController::class, 'createRole'])->middleware('permission:roles.create');
    Route::post('/roles/assign', [IdentityManagementController::class, 'assignRole'])->middleware('permission:roles.assign');
    Route::post('/permissions/assign', [IdentityManagementController::class, 'setPermission'])->middleware('permission:permissions.assign');
    Route::post('/roles/{role}/permissions', [IdentityManagementController::class, 'setRolePermission'])->middleware('permission:permissions.assign');
    Route::get('/tokens', [IdentityManagementController::class, 'tokens'])->middleware('permission:tokens.view');
    Route::post('/tokens', [IdentityManagementController::class, 'createToken'])->middleware('permission:tokens.create');
    Route::post('/tokens/{token}/revoke', [IdentityManagementController::class, 'tokenAction'])->defaults('action', 'revoke')->middleware('permission:tokens.revoke');
    Route::post('/tokens/{token}/rotate', [IdentityManagementController::class, 'tokenAction'])->defaults('action', 'rotate')->middleware('permission:tokens.rotate');
    Route::get('/events', [IdentityManagementController::class, 'events'])->middleware('permission:audit.view');
});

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
