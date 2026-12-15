<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>ورود | Modular CMS</title>
    <link rel="stylesheet" href="{{ asset('admin-assets/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('admin-assets/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('admin-assets/design-system.css') }}?v={{ filemtime(public_path('admin-assets/design-system.css')) }}">
    <script src="{{ asset('admin-assets/theme.js') }}"></script>
    <script defer src="{{ asset('admin-assets/login.js') }}"></script>
</head>
<body class="auth-page">
<main class="auth-shell">
    <section class="auth-card" aria-labelledby="login-title">
        <div class="auth-brand"><span class="brand-glyph" aria-hidden="true">⌘</span><div><strong>Modular CMS</strong><small>پنل مدیریت</small></div></div>
        <div class="auth-heading"><span class="eyebrow">ورود امن</span><h1 id="login-title">خوش آمدید</h1><p>برای ورود به پنل مدیریت، اطلاعات حساب خود را وارد کنید.</p></div>
        <form class="auth-form" data-login-form novalidate>
            <label for="email">ایمیل</label>
            <input id="email" name="email" type="email" autocomplete="username" placeholder="you@example.test" required>
            <label for="password">رمز عبور</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <label class="remember-row"><input name="remember" type="checkbox"><span>مرا به خاطر بسپار</span></label>
            <button class="primary-button" type="submit" data-login-submit>ورود به پنل</button>
            <p class="auth-message" data-login-message role="alert" hidden></p>
        </form>
        <form class="auth-form two-factor-form" data-two-factor-form hidden>
            <label for="two-factor-code">کد تأیید دومرحله‌ای</label>
            <input id="two-factor-code" name="code" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="20" required>
            <button class="primary-button" type="submit">تأیید و ورود</button>
            <p class="auth-message" data-two-factor-message role="alert" hidden></p>
        </form>
        <a class="back-link" href="{{ url('/') }}">بازگشت به سایت</a>
    </section>
</main>
</body>
</html>
