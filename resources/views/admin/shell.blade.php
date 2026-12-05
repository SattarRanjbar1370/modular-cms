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
    <link rel="stylesheet" href="{{ asset('admin-assets/admin.css') }}">
    <script defer src="{{ asset('admin-assets/admin.js') }}"></script>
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
>
    <aside class="admin-sidebar" data-sidebar aria-label="ناوبری اصلی">
        <div class="sidebar-brand">
            <a class="brand-mark" href="{{ url('/admin?view=dashboard') }}" data-admin-route="dashboard" aria-label="داشبورد Modular CMS">
                <span class="brand-glyph" aria-hidden="true">⌘</span>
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
                    <span class="nav-icon" aria-hidden="true">{{ $item['icon'] }}</span>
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
                <button class="icon-button" type="button" data-toast="اعلان‌ها در نسخه‌های بعدی متصل می‌شوند." aria-label="اعلان‌ها">♧</button>
                <button class="icon-button" type="button" data-theme-toggle aria-label="تغییر تم">☼</button>
                <form class="logout-form" method="post" action="{{ url('/auth/logout') }}" data-logout-form>
                    @csrf
                    <button class="text-button" type="submit">خروج</button>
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
                <button class="primary-button" type="button" data-toast="ماژول ایجاد محتوا در مرحله بعد فعال می‌شود.">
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
                    <span class="welcome-symbol" aria-hidden="true">✦</span>
                </div>

                <div class="stats-grid" aria-label="خلاصه وضعیت">
                    <article class="stat-card stat-card-primary"><span class="stat-icon" aria-hidden="true">▤</span><strong>۰</strong><span>مطالب</span><small>ماژول محتوا آماده اتصال</small></article>
                    <article class="stat-card"><span class="stat-icon" aria-hidden="true">◷</span><strong>۰</strong><span>بازدید امروز</span><small>آمار در مرحله بعد فعال می‌شود</small></article>
                    <article class="stat-card"><span class="stat-icon" aria-hidden="true">♙</span><strong>۱</strong><span>حساب فعال</span><small>حساب جاری شما</small></article>
                    <article class="stat-card"><span class="stat-icon" aria-hidden="true">✓</span><strong>۱۰۰٪</strong><span>سلامت هسته</span><small>نسخه {{ $cms['version'] }}</small></article>
                </div>

                <div class="dashboard-grid">
                    <section class="panel-card quick-panel">
                        <div class="panel-heading"><div><span class="eyebrow">دسترسی سریع</span><h2>شروع مدیریت</h2></div><span class="panel-icon" aria-hidden="true">⌁</span></div>
                        <div class="quick-links">
                            @foreach ($navigation as $item)
                                @if ($item['key'] !== 'dashboard')
                                    <a class="quick-link" href="{{ url('/admin?view='.$item['key']) }}" data-admin-route="{{ $item['key'] }}"><span class="nav-icon" aria-hidden="true">{{ $item['icon'] }}</span><span>{{ $item['label'] }}</span><span aria-hidden="true">←</span></a>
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

    <nav class="mobile-nav" data-mobile-nav aria-label="ناوبری موبایل">
        @foreach ($mobileNavigation as $item)
            <a class="mobile-nav-item{{ $loop->first ? ' is-active' : '' }}" href="{{ url('/admin?view='.$item['key']) }}" data-admin-route="{{ $item['key'] }}"><span aria-hidden="true">{{ $item['icon'] }}</span><small>{{ $item['label'] }}</small></a>
        @endforeach
        <button class="mobile-nav-item" type="button" data-more-toggle><span aria-hidden="true">⋮</span><small>بیشتر</small></button>
    </nav>
    <div class="more-menu" data-more-menu hidden>
        @foreach ($navigation as $item)
            <a href="{{ url('/admin?view='.$item['key']) }}" data-admin-route="{{ $item['key'] }}"><span aria-hidden="true">{{ $item['icon'] }}</span>{{ $item['label'] }}</a>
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
