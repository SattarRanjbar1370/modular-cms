<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $cms['name'] }}</title>
    <style>
        :root { color-scheme: light; font-family: Tahoma, Arial, sans-serif; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f5f7fb; color: #182230; }
        main { width: min(680px, calc(100% - 40px)); padding: 42px; background: #fff; border: 1px solid #e4e9f1; border-radius: 18px; box-shadow: 0 18px 50px rgba(20, 35, 60, .08); }
        .badge { display: inline-block; padding: 7px 12px; border-radius: 999px; background: #e7f8ef; color: #18794e; font-size: 13px; }
        h1 { margin: 22px 0 12px; font-size: clamp(30px, 6vw, 52px); letter-spacing: -.04em; }
        p { color: #5b6676; line-height: 1.9; font-size: 17px; }
        dl { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin: 28px 0 0; }
        dt, dd { margin: 0; padding: 14px 16px; background: #f7f9fc; border-radius: 10px; }
        dt { color: #657286; font-size: 13px; }
        dd { font-weight: 700; }
        @media (max-width: 520px) { main { padding: 28px; } dl { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main>
    <span class="badge">زیرساخت اولیه آماده است</span>
    <h1>{{ $cms['name'] }}</h1>
    <p>یک هسته سبک، مستقل و توسعه‌پذیر برای مدیریت محتوای سایت‌ها؛ آماده برای تکمیل مرحله‌های بعدی Modular CMS.</p>
    <dl>
        <dt>نسخه فعلی</dt>
        <dd>{{ $cms['version'] }}</dd>
        <dt>وضعیت نصب</dt>
        <dd>آماده توسعه محلی</dd>
    </dl>
</main>
</body>
</html>
