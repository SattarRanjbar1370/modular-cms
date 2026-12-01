# آمادگی هسته برای Installer

## آماده‌شده

- مرزهای Core، Content و قراردادهای ماژول‌ها مستقل هستند؛
- Module Registry manifest اعلانی، dependency، compatibility، health و جلوگیری از غیرفعال‌سازی Core را دارد؛
- قراردادهای Media، Comments، Messages، Theme و Visitor Analytics تعریف شده‌اند، بدون ایجاد جدول یا implementation بلااستفاده؛
- SQLهای versioned، Migrationهای توسعه و parity test وجود دارند؛
- SQLهای 0001 تا 0005 روی MySQL واقعی بررسی شده‌اند و نیاز به version history/preflight برای ارتقا مستند شده است؛
- هویت، authorization، audit، Resource Scope، settings، content snapshot و revision locking در Service layer اعمال می‌شوند؛
- CI شامل PHP 8.3/8.4 و MySQL واقعی است.

## باقی‌مانده برای فازهای بعد

- اتصال دیتابیس، schema runner و ایجاد owner در فازهای بعد؛ bootstrap مستقل و diagnostics پایه در فاز ۳.۱ آماده شده‌اند؛
- Updater با manifest/signature/checksum، lock، backup و recovery؛
- implementation رسانه، نظرات، پیام‌ها، قالب و آمار؛
- OpenAPI کامل و تولیدشده از routeهای نهایی؛
- تست cPanel و failure/recovery روی هاست واقعی.

## تصمیم معماری

فاز ۲.۴ فقط قرارداد و مرزهای قابل تست را تکمیل می‌کند. هیچ package ناشناس، service provider خارجی، کد قالب یا collector آمار در boot برنامه اجرا نمی‌شود. این مرزبندی ریسک supply-chain و تغییر ناخواسته داده را تا زمان طراحی Installer/Updater محدود می‌کند.
