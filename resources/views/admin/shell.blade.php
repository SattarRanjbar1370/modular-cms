@php
    $permissionJson = json_encode($permissions, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="پوسته پنل مدیریت Modular CMS">
    <title data-page-document-title>داشبورد | {{ $cms['name'] }}</title>
    <link rel="stylesheet" href="{{ asset('admin-assets/admin.css') }}?v={{ filemtime(public_path('admin-assets/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('admin-assets/community.css') }}?v={{ filemtime(public_path('admin-assets/community.css')) }}">
    <link rel="stylesheet" href="{{ asset('admin-assets/design-system.css') }}?v={{ filemtime(public_path('admin-assets/design-system.css')) }}">
    <script src="{{ asset('admin-assets/theme.js') }}"></script>
    <script defer src="{{ asset('admin-assets/tiptap-editor.js') }}?v={{ filemtime(public_path('admin-assets/tiptap-editor.js')) }}"></script>
    <script defer src="{{ asset('admin-assets/admin.js') }}?v={{ filemtime(public_path('admin-assets/admin.js')) }}"></script>
</head>
<body>
<div
    class="admin-shell"
    data-admin-shell
    data-theme="dark"
    data-sidebar-collapsed="false"
    data-permissions="{{ $permissionJson }}"
    data-cms-name="{{ $cms['name'] }}"
    data-cms-version="{{ $cms['version'] }}"
    data-live-feed-url="{{ url('/admin/changes') }}"
>
    <svg class="icon-library" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
        <symbol id="icon-home" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="m3 10 9-7 9 7v11h-7v-7h-4v7H3z"/></g></symbol>
        <symbol id="icon-file-text" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H5v18h14V8zM14 3v5h5M8 12h8M8 16h8"/></g></symbol>
        <symbol id="icon-layout" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="1"/><path d="M3 9h18M10 9v12"/></g></symbol>
        <symbol id="icon-image" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="1.5"/><path d="m3 18 5-5 4 4 4-6 5 7"/></g></symbol>
        <symbol id="icon-gallery" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></g></symbol>
        <symbol id="icon-message-circle" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11a9 9 0 0 1-13 8l-5 2 1-5a9 9 0 1 1 17-5Z"/><path d="M8 9h8M8 13h5"/></g></symbol>
        <symbol id="icon-mail" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3 6 9 7 9-7"/></g></symbol>
        <symbol id="icon-users" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v2"/></g></symbol>
        <symbol id="icon-settings" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m10 3-1 3-3 1-3 3 2 3-1 3 3 3 3-1 3 2 3-2 3-1v-4l2-3-3-3-3-1-1-3Z"/><circle cx="12" cy="12" r="3"/></g></symbol>
        <symbol id="icon-sun" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/></g></symbol>
        <symbol id="icon-moon" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 15a9 9 0 0 1-11-11 9 9 0 1 0 11 11Z"/></g></symbol>
        <symbol id="icon-bell" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17h14l-2-3V9a5 5 0 0 0-10 0v5zM10 21h4"/></g></symbol>
        <symbol id="icon-logout" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 4H4v16h6M9 12h12m-5-5 5 5-5 5"/></g></symbol>
        <symbol id="icon-more" viewBox="0 0 24 24"><path d="M12 5a2 2 0 1 1 0-4 2 2 0 0 1 0 4m0 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4m0 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4"/></symbol>
        <symbol id="icon-arrow-left" viewBox="0 0 24 24"><path d="m14 5-7 7 7 7 2-2-5-5 5-5z"/></symbol>
        <symbol id="icon-sparkle" viewBox="0 0 24 24"><path d="m12 1 2.5 8.5L23 12l-8.5 2.5L12 23l-2.5-8.5L1 12l8.5-2.5z"/></symbol>
        <symbol id="icon-file" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H5v18h14V8zM14 3v5h5M8 12h8M8 16h5"/></g></symbol>
        <symbol id="icon-clock" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/></g></symbol>
        <symbol id="icon-check" viewBox="0 0 24 24"><path d="M9 16.2 4.8 12 3 13.8l6 6L21 7.8 19.2 6z"/></symbol>
        <symbol id="icon-refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 0 0-14-4l-2 2V4h2v2.2A10 10 0 0 1 22 11zm-16 2a8 8 0 0 0 14 4l2-2v5h-2v-2.2A10 10 0 0 1 2 13z"/></symbol>
        <symbol id="icon-activity" viewBox="0 0 24 24"><path d="M3 13h4l2-8 4 14 2-6h6v2h-7l-1 4h-2L9 12l-1 3H3z"/></symbol>
    </svg>
    <aside class="admin-sidebar" data-sidebar aria-label="ناوبری اصلی">
        <div class="sidebar-brand">
            <a class="brand-mark" href="{{ url('/admin?view=dashboard') }}" data-admin-route="dashboard" aria-label="داشبورد Modular CMS">
                <span class="brand-glyph" aria-hidden="true"><svg><use href="#icon-sparkle"/></svg></span>
                <span class="brand-copy"><strong>Modular CMS</strong><small>مدیریت محتوا</small></span>
            </a>
            <button class="icon-button sidebar-collapse" type="button" data-sidebar-toggle aria-label="جمع کردن منوی کناری">«</button>
        </div>
        <nav class="sidebar-nav" data-admin-nav>
            <p class="nav-caption">منوی اصلی</p>
            @foreach ($navigation as $item)
                @if (in_array($item['key'], ['posts', 'users', 'settings'], true))
                    <p class="nav-caption">{{ ['posts' => 'انتشار', 'users' => 'مدیریت دسترسی', 'settings' => 'مدیریت سایت'][$item['key']] }}</p>
                @endif
                <a
                    class="nav-item{{ $loop->first ? ' is-active' : '' }}"
                    href="{{ url('/admin?view='.$item['key']) }}"
                    data-admin-route="{{ $item['key'] }}"
                    @if ($item['permission']) data-admin-permission="{{ $item['permission'] }}" @endif
                >
                    <span class="nav-icon" aria-hidden="true"><svg><use href="#icon-{{ $item['icon'] }}"/></svg></span>
                    <span class="nav-label">{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>
        <div class="sidebar-footer">
            <span class="status-dot" aria-hidden="true"></span>
            <span>سیستم آماده است</span>
            <small>{{ $cms['version'] }}</small>
        </div>
    </aside>

    <main class="admin-main">
        <header class="admin-topbar">
            <div class="topbar-user">
                <span class="avatar" aria-hidden="true">{{ mb_substr($user['name'] ?: 'م', 0, 1) }}</span>
                <span class="user-copy"><strong>{{ $user['name'] ?: 'کاربر' }}</strong><small>مدیر سیستم</small></span>
            </div>
            <div class="topbar-actions">
                <a class="topbar-link" href="{{ url('/') }}" target="_blank" rel="noopener">نمایش سایت <span aria-hidden="true">↗</span></a>
                <span class="live-status" data-live-status data-state="connecting"><i aria-hidden="true"></i><span>در حال اتصال</span></span>
                <button class="icon-button" type="button" data-toast="اعلان‌ها در نسخه‌های بعدی متصل می‌شوند." aria-label="اعلان‌ها"><svg><use href="#icon-bell"/></svg></button>
                <button class="icon-button" type="button" data-theme-toggle aria-label="تغییر تم"><svg class="theme-icon theme-icon-light"><use href="#icon-sun"/></svg><svg class="theme-icon theme-icon-dark"><use href="#icon-moon"/></svg></button>
                <select class="theme-select" data-theme-select aria-label="ظاهر پنل"><option value="system">مطابق سیستم</option><option value="light">روشن</option><option value="dark">تاریک</option></select>
                <form class="logout-form" method="post" action="{{ url('/auth/logout') }}" data-logout-form>
                    @csrf
                    <button class="logout-button" type="submit"><svg aria-hidden="true"><use href="#icon-logout"/></svg><span>خروج</span></button>
                </form>
            </div>
        </header>

        <div class="admin-content-wrap">
            <div class="page-heading">
                <div>
                    <span class="eyebrow">{{ $cms['name'] }}</span>
                    <h1 data-page-title>داشبورد</h1>
                    <p data-page-subtitle>نمای کلی وضعیت سایت و دسترسی سریع به بخش‌های مدیریتی</p>
                </div>
                <button class="primary-button" type="button" data-shell-create>
                    <span aria-hidden="true">＋</span> مطلب جدید
                </button>
            </div>

            <section id="admin-content" class="admin-content" data-admin-content aria-live="polite">
                <div class="welcome-card">
                    <div>
                        <span class="eyebrow">خوش آمدید</span>
                        <h2>مدیریت سایت، ساده و یکپارچه</h2>
                        <p>پوسته پنل مدیریت Modular CMS آماده است. ماژول‌های تخصصی در مرحله‌های بعدی روی همین زیرساخت اضافه می‌شوند.</p>
                    </div>
                    <span class="welcome-symbol" aria-hidden="true"><svg><use href="#icon-sparkle"/></svg></span>
                </div>

                <div class="stats-grid" aria-label="خلاصه وضعیت">
                    <article class="stat-card stat-card-primary"><span class="stat-icon" aria-hidden="true"><svg><use href="#icon-file"/></svg></span><strong data-dashboard-metric="posts">۰</strong><span>مطالب و صفحات</span><small>تعداد فعلی محتوای ثبت‌شده</small></article>
                    <article class="stat-card"><span class="stat-icon" aria-hidden="true"><svg><use href="#icon-clock"/></svg></span><strong>۰</strong><span>بازدید امروز</span><small>آمار در مرحله بعد فعال می‌شود</small></article>
                    <article class="stat-card"><span class="stat-icon" aria-hidden="true"><svg><use href="#icon-users"/></svg></span><strong data-dashboard-metric="active_users">۱</strong><span>حساب فعال</span><small>تعداد حساب‌های فعال</small></article>
                    <article class="stat-card"><span class="stat-icon" aria-hidden="true"><svg><use href="#icon-check"/></svg></span><strong data-dashboard-metric="health">۱۰۰٪</strong><span>سلامت هسته</span><small>وضعیت فعلی سرویس‌ها</small></article>
                </div>

                <div class="dashboard-grid">
                    <section class="panel-card quick-panel">
                        <div class="panel-heading"><div><span class="eyebrow">دسترسی سریع</span><h2>شروع مدیریت</h2></div><span class="panel-icon" aria-hidden="true"><svg><use href="#icon-sparkle"/></svg></span></div>
                        <div class="quick-links">
                            @foreach ($navigation as $item)
                                @if ($item['key'] !== 'dashboard')
                                    <a class="quick-link" href="{{ url('/admin?view='.$item['key']) }}" data-admin-route="{{ $item['key'] }}"><span class="nav-icon" aria-hidden="true"><svg><use href="#icon-{{ $item['icon'] }}"/></svg></span><span>{{ $item['label'] }}</span><span class="quick-arrow" aria-hidden="true"><svg><use href="#icon-arrow-left"/></svg></span></a>
                                @endif
                            @endforeach
                        </div>
                    </section>
                    <section class="panel-card status-panel">
                        <div class="panel-heading"><div><span class="eyebrow">وضعیت زیرساخت</span><h2>همه‌چیز آماده است</h2></div><span class="health-badge"><i></i> سالم</span></div>
                        <div class="health-list">
                            <div><span>هسته CMS</span><strong>{{ $cms['version'] }}</strong></div>
                            <div><span>احراز هویت</span><strong>فعال</strong></div>
                            <div><span>دسترسی‌ها</span><strong>{{ count($permissions) }} مجوز مؤثر</strong></div>
                        </div>
                    </section>
                </div>
            </section>
        </div>
    </main>

    <template data-media-template>@include('admin.media')</template>
    <template data-gallery-template>@include('admin.galleries')</template>
    <template data-identity-template>@include('admin.identity')</template>
    <template data-content-template>@include('admin.content')</template>
    <template data-comments-template>@include('admin.comments')</template>
    <template data-messages-template>@include('admin.messages')</template>
    <template data-settings-template>@include('admin.settings')</template>

    <nav class="mobile-nav" data-mobile-nav aria-label="ناوبری موبایل">
        @foreach ($mobileNavigation as $item)
            <a class="mobile-nav-item{{ $loop->first ? ' is-active' : '' }}" href="{{ url('/admin?view='.$item['key']) }}" data-admin-route="{{ $item['key'] }}"><span aria-hidden="true"><svg><use href="#icon-{{ $item['icon'] }}"/></svg></span><small>{{ $item['label'] }}</small></a>
        @endforeach
        <button class="mobile-nav-item" type="button" data-more-toggle><span aria-hidden="true"><svg><use href="#icon-more"/></svg></span><small>بیشتر</small></button>
    </nav>
    <div class="more-menu" data-more-menu hidden>
        @foreach ($navigation as $item)
            <a href="{{ url('/admin?view='.$item['key']) }}" data-admin-route="{{ $item['key'] }}"><span aria-hidden="true"><svg><use href="#icon-{{ $item['icon'] }}"/></svg></span>{{ $item['label'] }}</a>
        @endforeach
    </div>

    <div class="toast-region" data-toast-region aria-live="polite" aria-atomic="true"></div>
    <dialog class="confirm-dialog" data-confirm-dialog>
        <form method="dialog" class="dialog-card">
            <span class="dialog-icon" aria-hidden="true">!</span>
            <h2 data-dialog-title>تأیید عملیات</h2>
            <p data-dialog-message>آیا از انجام این عملیات مطمئن هستید؟</p>
            <div class="dialog-actions"><button value="cancel" class="secondary-button">انصراف</button><button value="confirm" class="danger-button">تأیید</button></div>
        </form>
    </dialog>
</div>
</body>
</html>
