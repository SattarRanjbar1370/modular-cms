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
        <symbol id="icon-home" viewBox="0 0 24 24"><path d="M3 10.8 12 3l9 7.8v9.7a.5.5 0 0 1-.5.5h-6v-6h-5v6h-6a.5.5 0 0 1-.5-.5z"/></symbol>
        <symbol id="icon-file-text" viewBox="0 0 24 24"><path d="M6 2h8l6 6v13a1 1 0 0 1-1 1H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2m7 1.8V9h5.2zM8 12v2h8v-2zm0 4v2h8v-2z"/></symbol>
        <symbol id="icon-layout" viewBox="0 0 24 24"><path d="M3 4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3H3zm0 5h8v13H5a2 2 0 0 1-2-2zm10 0h8v11a2 2 0 0 1-2 2h-6z"/></symbol>
        <symbol id="icon-image" viewBox="0 0 24 24"><path d="M4 3h16a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2m2 3a2 2 0 1 0 0 4 2 2 0 0 0 0-4m14 11-5-6-4 5-2-2-5 5h16z"/></symbol>
        <symbol id="icon-gallery" viewBox="0 0 24 24"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/></symbol>
        <symbol id="icon-message-circle" viewBox="0 0 24 24"><path d="M12 3a9 9 0 0 0-7.5 14l-1 4 4.4-1.1A9 9 0 1 0 12 3m-4 8h8v2H8zm0-4h8v2H8z"/></symbol>
        <symbol id="icon-mail" viewBox="0 0 24 24"><path d="M3 4h18a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2m9 9L3 7v11h18V7zm0-2 7-5H5z"/></symbol>
        <symbol id="icon-users" viewBox="0 0 24 24"><path d="M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8m7-1a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M2 20v-2a7 7 0 0 1 14 0v2zm15-7a5.8 5.8 0 0 1 5 5.8V20h-4v-2a8.8 8.8 0 0 0-1-4z"/></symbol>
        <symbol id="icon-settings" viewBox="0 0 24 24"><path d="m19.4 13 .1-1-.1-1 2-1.6-2-3.5-2.4 1a8 8 0 0 0-1.7-1L15 3h-4l-.4 2.9a8 8 0 0 0-1.7 1l-2.4-1-2 3.5 2 1.6-.1 1 .1 1-2 1.6 2 3.5 2.4-1a8 8 0 0 0 1.7 1L11 22h4l.4-2.9a8 8 0 0 0 1.7-1l2.4 1 2-3.5zM13 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8"/></symbol>
        <symbol id="icon-sun" viewBox="0 0 24 24"><path d="M11 1h2v4h-2zm0 18h2v4h-2zM1 11h4v2H1zm18 0h4v2h-4zM4 5.4 5.4 4l2.8 2.8-1.4 1.4zm12.4 12.4 1.4-1.4 2.8 2.8-1.4 1.4zM4 19.8 6.8 17l1.4 1.4-2.8 2.8zM17 6.8 19.8 4l1.4 1.4-2.8 2.8zM12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10"/></symbol>
        <symbol id="icon-moon" viewBox="0 0 24 24"><path d="M20.5 15.4A9 9 0 0 1 8.6 3.5 9.5 9.5 0 1 0 20.5 15.4"/></symbol>
        <symbol id="icon-bell" viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 11h4a2 2 0 0 1-4 0"/></symbol>
        <symbol id="icon-logout" viewBox="0 0 24 24"><path d="M10 3H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6v-3H5V6h5zm7 3-2.1 2.1 2.4 2.4H9v3h8.3l-2.4 2.4L17 18l6-6z"/></symbol>
        <symbol id="icon-more" viewBox="0 0 24 24"><path d="M12 5a2 2 0 1 1 0-4 2 2 0 0 1 0 4m0 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4m0 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4"/></symbol>
        <symbol id="icon-arrow-left" viewBox="0 0 24 24"><path d="m14 5-7 7 7 7 2-2-5-5 5-5z"/></symbol>
        <symbol id="icon-sparkle" viewBox="0 0 24 24"><path d="m12 1 2.5 8.5L23 12l-8.5 2.5L12 23l-2.5-8.5L1 12l8.5-2.5z"/></symbol>
        <symbol id="icon-file" viewBox="0 0 24 24"><path d="M5 2h9l6 6v13a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2m8 2v5h5zM7 12h10v2H7zm0 4h10v2H7z"/></symbol>
        <symbol id="icon-clock" viewBox="0 0 24 24"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20m1 4v5.6l4 2.4-1 1.7-5-3V6z"/></symbol>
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
                <button class="primary-button" type="button" data-shell-create data-toast="ماژول ایجاد محتوا در مرحله بعد فعال می‌شود.">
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
