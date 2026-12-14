<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Core\VersionInfo;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminShellController extends Controller
{
    /** @var list<string> */
    private const PANEL_PERMISSIONS = [
        'posts.view',
        'pages.view',
        'categories.view',
        'tags.view',
        'media.view',
        'gallery.view',
        'comments.view',
        'messages.view',
        'users.view',
        'settings.view',
        'updates.view',
        'system.view',
    ];

    public function __invoke(Request $request, VersionInfo $version, AuthorizationService $authorization): View
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        $permissions = $authorization->effectivePermissions($actor);
        abort_unless($this->canAccessPanel($permissions), 403);

        $navigation = [
            ['key' => 'dashboard', 'label' => 'داشبورد', 'icon' => 'home', 'permission' => null],
            ['key' => 'posts', 'label' => 'مطالب', 'icon' => 'file-text', 'permission' => 'posts.view'],
            ['key' => 'pages', 'label' => 'صفحات', 'icon' => 'layout', 'permission' => 'pages.view'],
            ['key' => 'media', 'label' => 'رسانه', 'icon' => 'image', 'permission' => 'media.view'],
            ['key' => 'galleries', 'label' => 'گالری', 'icon' => 'gallery', 'permission' => 'gallery.view'],
            ['key' => 'comments', 'label' => 'دیدگاه‌ها', 'icon' => 'message-circle', 'permission' => 'comments.view'],
            ['key' => 'messages', 'label' => 'پیام‌ها', 'icon' => 'mail', 'permission' => 'messages.view'],
            ['key' => 'users', 'label' => 'کاربران', 'icon' => 'users', 'permission' => 'users.view'],
            ['key' => 'settings', 'label' => 'تنظیمات', 'icon' => 'settings', 'permission' => 'settings.view'],
            ['key' => 'updates', 'label' => 'به‌روزرسانی', 'icon' => 'refresh', 'permission' => 'updates.view'],
            ['key' => 'system', 'label' => 'سیستم', 'icon' => 'activity', 'permission' => 'system.view'],
        ];

        $navigation = array_values(array_filter(
            $navigation,
            fn (array $item): bool => $item['permission'] === null
                || in_array($item['permission'], $permissions, true),
        ));

        return view('admin.shell', [
            'cms' => $version->details(),
            'user' => $actor->only(['name', 'email']),
            'permissions' => array_values($permissions),
            'navigation' => $navigation,
            'mobileNavigation' => array_slice($navigation, 0, 4),
        ]);
    }

    /** @param list<string> $permissions */
    private function canAccessPanel(array $permissions): bool
    {
        foreach (self::PANEL_PERMISSIONS as $permission) {
            if (in_array($permission, $permissions, true)) {
                return true;
            }
        }

        return false;
    }
}
