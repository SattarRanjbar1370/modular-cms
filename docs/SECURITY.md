# الزامات امنیتی

## اصول پایه

- deny by default برای route، فایل و permission؛
- secretها فقط از environment یا secret store؛
- هیچ `.env`، backup، dump، log، token یا کلید در Git؛
- public document root فقط `public/`؛
- خطاهای عمومی بدون stack trace و اطلاعات DB؛
- همه عملیات حساس audit و قابل ردیابی.

## هویت و دسترسی

- استفاده از guard استاندارد Laravel و session regeneration؛
- password hashing با الگوریتم امن و سیاست حداقل طول؛
- rate limiting برای login، reset و API update؛
- permissionهای مستقل از نام route؛
- جلوگیری از حذف administrator آخر؛
- logout کامل، لغو session و محافظت CSRF؛
- authorization در policy/service، نه فقط مخفی‌کردن دکمه UI.

## فایل و upload

- بررسی extension، MIME واقعی، اندازه، نام و محتوای فایل؛
- ممنوعیت SVG و محتوای اجرایی تا زمان طراحی sanitizer؛
- نام تصادفی و عدم اعتماد به نام کاربر؛
- storage غیرعمومی برای فایل‌هایی که نباید مستقیم اجرا شوند؛
- جلوگیری از path traversal، symlink و overwrite؛
- ثبت مالکیت و usage رسانه.

## Update و installer

- امضای دیجیتال و checksum اجباری؛
- manifest allowlist و جلوگیری از archive traversal؛
- lock تک‌عملیاتی و idempotency؛
- backup قبل از تغییر و health check بعد از تغییر؛
- ثبت release، migration و نتیجه عملیات؛
- API key به‌صورت hash و با nonce/timestamp؛
- عدم اعتماد به header یا URL ورودی برای تعیین مسیر فایل.

## داده و حریم خصوصی

- کمینه‌سازی IP و user agent در آمار؛
- retention قابل تنظیم برای visit logs، audit logs و پیام‌ها؛
- export/delete مطابق نیاز سایت و قانون محلی؛
- عدم نمایش محتوای خصوصی در diagnostics، exception یا CI log.

## انتشار متن‌باز

پیش از هر release باید secret scan، dependency audit، license review، تست archive، بررسی manifest/signature و بررسی فهرست فایل‌های release انجام شود. تاریخچه پروژه مرجع یا هر فایل خارج از پروژه جدید به‌صورت خودکار وارد این repository نمی‌شود.
