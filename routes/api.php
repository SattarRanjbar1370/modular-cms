<?php

use App\Http\Controllers\Core\SettingsController;
use App\Http\Controllers\Identity\AccessController;
use App\Http\Controllers\Identity\AgentController;
use App\Http\Controllers\Identity\IdentityController;
use App\Http\Controllers\Identity\TokenController;
use App\Http\Controllers\Identity\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:api', 'throttle:api', 'operation.limit'])->group(function (): void {
    Route::get('/identity/me', [IdentityController::class, 'me']);

    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create');
    Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->middleware('permission:users.suspend');
    Route::post('/users/{user}/activate', [UserController::class, 'activate'])->middleware('permission:users.update');

    Route::post('/agents', [AgentController::class, 'store'])->middleware('permission:agents.create');
    Route::get('/agents/{agent}', [AgentController::class, 'show'])->middleware('permission:agents.view');
    Route::post('/agents/{agent}/suspend', [AgentController::class, 'suspend'])->middleware('permission:agents.suspend');
    Route::post('/agents/{agent}/activate', [AgentController::class, 'activate'])->middleware('permission:agents.update');

    Route::post('/tokens', [TokenController::class, 'store'])->middleware('permission:tokens.create');
    Route::post('/tokens/{token}/revoke', [TokenController::class, 'revoke'])->middleware('permission:tokens.revoke');
    Route::post('/tokens/{token}/rotate', [TokenController::class, 'rotate'])->middleware('permission:tokens.rotate');

    Route::post('/access/roles', [AccessController::class, 'assignRole'])->middleware('permission:roles.assign');
    Route::post('/access/permissions', [AccessController::class, 'setPermission'])->middleware('permission:permissions.assign');

    Route::get('/settings', [SettingsController::class, 'index'])->middleware('permission:settings.view');
    Route::get('/settings/{settingKey}', [SettingsController::class, 'show'])
        ->where('settingKey', '[A-Za-z0-9._:-]+')
        ->middleware('permission:settings.view');
    Route::put('/settings/{settingKey}', [SettingsController::class, 'update'])
        ->where('settingKey', '[A-Za-z0-9._:-]+')
        ->middleware('permission:settings.update');
});
