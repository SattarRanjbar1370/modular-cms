<?php

use App\Http\Controllers\AdminChangeFeedController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\Content\PageController;
use App\Http\Controllers\Content\PostController;
use App\Http\Controllers\Content\TaxonomyController;
use App\Http\Controllers\Core\SettingsController;
use App\Http\Controllers\Identity\AccessController;
use App\Http\Controllers\Identity\AgentController;
use App\Http\Controllers\Identity\IdentityController;
use App\Http\Controllers\Identity\TokenController;
use App\Http\Controllers\Identity\UserController;
use App\Http\Controllers\Media\GalleryController;
use App\Http\Controllers\Media\MediaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:api', 'throttle:api', 'operation.limit', 'maintenance.write'])->group(function (): void {
    Route::get('/identity/me', [IdentityController::class, 'me']);
    Route::get('/admin/changes', AdminChangeFeedController::class)->middleware('permission:audit.view');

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

    Route::get('/galleries', [GalleryController::class, 'index'])->middleware('permission:gallery.view');
    Route::post('/galleries', [GalleryController::class, 'store'])->middleware('permission:gallery.create');
    Route::get('/galleries/{gallery}', [GalleryController::class, 'show'])->middleware('permission:gallery.view');
    Route::put('/galleries/{gallery}', [GalleryController::class, 'update'])->middleware('permission:gallery.update');
    Route::post('/galleries/{gallery}/duplicate', [GalleryController::class, 'duplicate'])->middleware('permission:gallery.create');
    Route::delete('/galleries/{gallery}', [GalleryController::class, 'destroy'])->middleware('permission:gallery.delete');
    Route::get('/media', [MediaController::class, 'index']);
    Route::post('/media/upload', [MediaController::class, 'upload']);
    Route::put('/media/{media}', [MediaController::class, 'update'])->middleware('permission:media.update');
    Route::delete('/media/{media}', [MediaController::class, 'destroy'])->middleware('permission:media.delete');
    Route::get('/media/{media}/file/{variant?}', [MediaController::class, 'file'])->where('variant', 'optimized|thumbnail|original')->middleware('permission:media.view');

    Route::get('/posts', [PostController::class, 'index']);
    Route::post('/posts', [PostController::class, 'store']);
    Route::get('/posts/{post}', [PostController::class, 'show']);
    Route::put('/posts/{post}', [PostController::class, 'update']);
    Route::post('/posts/{post}/transition', [PostController::class, 'transition']);
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);
    Route::post('/posts/{post}/restore', [PostController::class, 'restore'])->withTrashed();
    Route::delete('/posts/{post}/force', [PostController::class, 'forceDestroy'])->withTrashed();
    Route::get('/posts/{post}/revisions', [PostController::class, 'revisions']);
    Route::post('/posts/{post}/revisions/{revision}/restore', [PostController::class, 'restoreRevision']);

    Route::get('/pages', [PageController::class, 'index']);
    Route::post('/pages', [PageController::class, 'store']);
    Route::get('/pages/{page}', [PageController::class, 'show']);
    Route::put('/pages/{page}', [PageController::class, 'update']);
    Route::post('/pages/{page}/transition', [PageController::class, 'transition']);
    Route::delete('/pages/{page}', [PageController::class, 'destroy']);
    Route::post('/pages/{page}/restore', [PageController::class, 'restore'])->withTrashed();
    Route::delete('/pages/{page}/force', [PageController::class, 'forceDestroy'])->withTrashed();
    Route::get('/pages/{page}/revisions', [PageController::class, 'revisions']);
    Route::post('/pages/{page}/revisions/{revision}/restore', [PageController::class, 'restoreRevision']);

    Route::get('/categories', [TaxonomyController::class, 'categories']);
    Route::post('/categories', [TaxonomyController::class, 'storeCategory']);
    Route::put('/categories/{category}', [TaxonomyController::class, 'updateCategory']);
    Route::delete('/categories/{category}', [TaxonomyController::class, 'destroyCategory']);
    Route::post('/categories/{category}/restore', [TaxonomyController::class, 'restoreCategory'])->withTrashed();

    Route::get('/tags', [TaxonomyController::class, 'tags']);
    Route::post('/tags', [TaxonomyController::class, 'storeTag']);
    Route::put('/tags/{tag}', [TaxonomyController::class, 'updateTag']);
    Route::delete('/tags/{tag}', [TaxonomyController::class, 'destroyTag']);
    Route::post('/tags/{tag}/restore', [TaxonomyController::class, 'restoreTag'])->withTrashed();

    Route::get('/comments', [CommunityController::class, 'comments'])->middleware('permission:comments.view');
    Route::post('/comments', [CommunityController::class, 'storeComment'])->middleware('permission:comments.create');
    Route::post('/comments/{comment}/reply', [CommunityController::class, 'replyComment'])->middleware('permission:comments.update');
    Route::post('/comments/{comment}/report', [CommunityController::class, 'reportComment']);
    Route::post('/comments/{comment}/moderate', [CommunityController::class, 'moderateComment'])->middleware('permission:comments.approve');

    Route::get('/messages', [CommunityController::class, 'messages'])->middleware('permission:messages.view');
    Route::post('/messages', [CommunityController::class, 'storeMessage'])->middleware('permission:messages.create');
    Route::post('/messages/{message}/read', [CommunityController::class, 'markMessageRead'])->middleware('permission:messages.update');
    Route::post('/messages/{message}/archive', [CommunityController::class, 'archiveMessage'])->middleware('permission:messages.update');
    Route::post('/messages/{message}/reply', [CommunityController::class, 'replyMessage'])->middleware('permission:messages.update');
    Route::post('/messages/{message}/assign', [CommunityController::class, 'assignMessage'])->middleware('permission:messages.update');
});
