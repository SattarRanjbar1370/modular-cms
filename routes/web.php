<?php

use App\Contracts\Core\VersionInfo;
use App\Http\Controllers\Admin\AdminContentController;
use App\Http\Controllers\Admin\AdminShellController;
use App\Http\Controllers\Admin\IdentityManagementController;
use App\Http\Controllers\AdminChangeFeedController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\Content\PageController;
use App\Http\Controllers\Content\PostController;
use App\Http\Controllers\Content\PublicContentController;
use App\Http\Controllers\Content\SeoController;
use App\Http\Controllers\Content\TaxonomyController;
use App\Http\Controllers\Identity\AuthenticationController;
use App\Http\Controllers\Identity\OwnershipController;
use App\Http\Controllers\Media\GalleryController;
use App\Http\Controllers\Media\MediaController;
use App\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

Route::get('/', function (VersionInfo $version) {
    return view('welcome', ['cms' => $version->details()]);
});

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/media/{media}/{variant?}', [MediaController::class, 'publicFile'])->where('variant', 'optimized|thumbnail|original')->name('media.public');
Route::prefix('admin/media')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/', [MediaController::class, 'index'])->middleware('permission:media.view');
    Route::post('/upload', [MediaController::class, 'upload'])->middleware('permission:media.create');
    Route::put('/{media}', [MediaController::class, 'update'])->middleware('permission:media.update');
    Route::delete('/{media}', [MediaController::class, 'destroy'])->middleware('permission:media.delete');
    Route::get('/{media}/file/{variant?}', [MediaController::class, 'file'])->where('variant', 'optimized|thumbnail|original')->middleware('permission:media.view');
});
Route::prefix('admin/galleries')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/', [GalleryController::class, 'index'])->middleware('permission:gallery.view');
    Route::post('/', [GalleryController::class, 'store'])->middleware('permission:gallery.create');
    Route::get('/{gallery}', [GalleryController::class, 'show'])->middleware('permission:gallery.view');
    Route::put('/{gallery}', [GalleryController::class, 'update'])->middleware('permission:gallery.update');
    Route::post('/{gallery}/duplicate', [GalleryController::class, 'duplicate'])->middleware('permission:gallery.create');
    Route::delete('/{gallery}', [GalleryController::class, 'destroy'])->middleware('permission:gallery.delete');
});
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::post('/comments', [CommunityController::class, 'storeComment'])->middleware(['maintenance.write', 'throttle:api']);
Route::post('/comments/{comment}/report', [CommunityController::class, 'reportComment'])->middleware(['maintenance.write', 'throttle:api']);
Route::post('/contact', [CommunityController::class, 'storeMessage'])->middleware(['maintenance.write', 'throttle:api']);

Route::get('/posts/{slug}', [PublicContentController::class, 'post'])->where('slug', '[^/]+')->name('public.posts.show');
Route::get('/pages/{slug}', [PublicContentController::class, 'page'])->where('slug', '[^/]+')->name('public.pages.show');

Route::get('/login', fn () => view('auth.login'))->name('login');

Route::get('/admin', AdminShellController::class)
    ->middleware(['auth:web', 'active.user'])
    ->name('admin.shell');

Route::middleware(['auth:web', 'active.user', 'throttle:api'])->group(function (): void {
    Route::get('/admin/dashboard', AdminDashboardController::class);
    Route::get('/admin/changes', AdminChangeFeedController::class);
});

Route::prefix('admin/content')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/posts', [PostController::class, 'index'])->middleware('permission:posts.view');
    Route::post('/posts', [PostController::class, 'store']);
    Route::post('/posts/bulk', [AdminContentController::class, 'bulkPosts']);
    Route::get('/posts/{post}/revisions', [PostController::class, 'revisions']);
    Route::post('/posts/{post}/revisions/{revision}/restore', [PostController::class, 'restoreRevision']);
    Route::post('/posts/{post}/duplicate', [AdminContentController::class, 'duplicatePost']);
    Route::get('/posts/{post}', [PostController::class, 'show']);
    Route::put('/posts/{post}', [PostController::class, 'update']);
    Route::post('/posts/{post}/transition', [PostController::class, 'transition']);
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);
    Route::post('/posts/{post}/restore', [PostController::class, 'restore'])->withTrashed();
    Route::delete('/posts/{post}/force', [PostController::class, 'forceDestroy'])->withTrashed();

    Route::get('/pages', [PageController::class, 'index'])->middleware('permission:pages.view');
    Route::post('/pages', [PageController::class, 'store']);
    Route::post('/pages/bulk', [AdminContentController::class, 'bulkPages']);
    Route::get('/pages/{page}/revisions', [PageController::class, 'revisions']);
    Route::post('/pages/{page}/revisions/{revision}/restore', [PageController::class, 'restoreRevision']);
    Route::post('/pages/{page}/duplicate', [AdminContentController::class, 'duplicatePage']);
    Route::get('/pages/{page}', [PageController::class, 'show']);
    Route::put('/pages/{page}', [PageController::class, 'update']);
    Route::post('/pages/{page}/transition', [PageController::class, 'transition']);
    Route::delete('/pages/{page}', [PageController::class, 'destroy']);
    Route::post('/pages/{page}/restore', [PageController::class, 'restore'])->withTrashed();
    Route::delete('/pages/{page}/force', [PageController::class, 'forceDestroy'])->withTrashed();

    Route::get('/categories', [TaxonomyController::class, 'categories'])->middleware('permission:categories.view');
    Route::post('/categories', [TaxonomyController::class, 'storeCategory']);
    Route::put('/categories/{category}', [TaxonomyController::class, 'updateCategory']);
    Route::delete('/categories/{category}', [TaxonomyController::class, 'destroyCategory']);
    Route::post('/categories/{category}/restore', [TaxonomyController::class, 'restoreCategory'])->withTrashed();
    Route::get('/tags', [TaxonomyController::class, 'tags'])->middleware('permission:tags.view');
    Route::post('/tags', [TaxonomyController::class, 'storeTag']);
    Route::put('/tags/{tag}', [TaxonomyController::class, 'updateTag']);
    Route::delete('/tags/{tag}', [TaxonomyController::class, 'destroyTag']);
    Route::post('/tags/{tag}/restore', [TaxonomyController::class, 'restoreTag'])->withTrashed();
});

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

Route::prefix('admin/comments')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/', [CommunityController::class, 'comments'])->middleware('permission:comments.view');
    Route::post('/bulk', [CommunityController::class, 'bulkComments'])->middleware('permission:comments.update');
    Route::post('/{comment}/moderate', [CommunityController::class, 'moderateComment'])->middleware('permission:comments.approve');
    Route::delete('/{comment}', [CommunityController::class, 'destroyComment'])->middleware('permission:comments.delete');
    Route::post('/{comment}/restore', [CommunityController::class, 'restoreComment'])->withTrashed()->middleware('permission:comments.update');
});

Route::prefix('admin/messages')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/', [CommunityController::class, 'messages'])->middleware('permission:messages.view');
    Route::post('/{message}/read', [CommunityController::class, 'markMessageRead'])->middleware('permission:messages.update');
    Route::post('/{message}/archive', [CommunityController::class, 'archiveMessage'])->middleware('permission:messages.update');
    Route::post('/{message}/reply', [CommunityController::class, 'replyMessage'])->middleware('permission:messages.update');
    Route::post('/{message}/assign', [CommunityController::class, 'assignMessage'])->middleware('permission:messages.update');
});

Route::prefix('admin/system')->middleware(['auth:web', 'active.user'])->group(function (): void {
    Route::get('/', [SystemController::class, 'overview'])->middleware('permission:system.view');
    Route::get('/summary', [SystemController::class, 'summary'])->middleware('permission:settings.view');
    Route::get('/updater', [SystemController::class, 'updaterStatus'])->middleware('permission:updates.view');
    Route::post('/updater/check', [SystemController::class, 'checkUpdater'])->middleware(['permission:updates.view', 'maintenance.write', 'throttle:api']);
    Route::get('/health', [SystemController::class, 'overview'])->middleware('permission:diagnostics.view');
    Route::put('/modules/{slug}', [SystemController::class, 'setModule'])->middleware('permission:system.manage');
});

Route::prefix('admin/settings')->middleware(['auth:web', 'active.user', 'maintenance.write'])->group(function (): void {
    Route::get('/', [AdminSettingsController::class, 'index'])->middleware('permission:settings.view');
    Route::put('/{settingKey}', [AdminSettingsController::class, 'update'])->where('settingKey', '[A-Za-z0-9._:-]+')->middleware('permission:settings.update');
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
