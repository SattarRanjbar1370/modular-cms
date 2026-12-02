# معماری نصاب مستقل فاز ۳.۱

## هدف و مرز

در فاز ۳.۱ یک Control Plane مستقل برای bootstrap نصاب و Diagnostics محیط اضافه شده است. این بخش عمداً به Laravel، `vendor/autoload.php`، Composer، Artisan، Node.js یا دیتابیس وابسته نیست. اتصال دیتابیس، اجرای SQL، ساخت owner و ثبت نصب در فازهای بعدی انجام می‌شوند.

## مرز فایل‌ها

```text
installer/
  bootstrap.php             # bootstrap مستقل و autoloader محدود
  config.php                # تنظیمات غیرحساس نصاب
  bin/generate-setup-token.php
  src/
    Contracts/              # قراردادهای حداقلی Diagnostics
    Diagnostics/             # بررسی‌های محیط
    Http/                    # application و routeهای نصاب
    Security/                # token، session، rate limit و lock
    State/                   # state machine نصب
    Support/                 # مسیرها و ذخیره‌سازی اتمیک
public/installer/
  index.php                 # تنها entry point عمومی
  assets/installer.css
storage/installer/           # خارج از public؛ runtime محلی و production
  installed.marker           # فقط پس از نصب واقعی در فاز ۳.۳ فعال می‌شود
```

`public/installer/index.php` فقط bootstrap مستقل را فراخوانی می‌کند. فایل‌های داخلی `installer/src`، hash توکن، state، session و lock نباید داخل document root قابل دریافت باشند.

## مسیرهای lifecycle

- `GET /installer/`: ورود یا داشبورد کنترل‌شده؛
- `POST /installer/login`: بررسی Setup Token با CSRF و rate limit؛
- `POST /installer/diagnostics`: اجرای اتمیک Diagnostics با lock؛
- `POST /installer/logout`: پایان نشست و حذف cookie.

در این فاز state فقط وضعیت Diagnostics را ثبت می‌کند و هیچ مسیر موفقی برای اعلام نصب نهایی وجود ندارد. وضعیت‌ها شامل `not_started`، `diagnostics_running`، `diagnostics_failed` و `diagnostics_passed` هستند؛ وضعیت‌های مراحل بعد نیز به‌صورت محافظت‌شده در مدل state رزرو شده‌اند.

`installed.marker` منبع مستقل تشخیص نصب واقعی است. مقدار `installed` در `state.json` به‌تنهایی اعتبار امنیتی ندارد و نمی‌تواند یک نصب آزمایشی را قفل کند. ایجاد marker فقط برای flow واقعی نصب رزرو شده و در فاز ۳.۱.۱ اجرا نمی‌شود.

## استقرار ترجیحی

در هاست اشتراکی، کل پروژه و `storage` باید خارج از `public_html` باشند و فقط محتوای `public/` در document root قرار گیرد. اگر مجبور به استفاده از wrapper عمومی هستیم، wrapper باید به مسیر private واقعی اشاره کند و کد داخلی، `.env`، `vendor` و state هرگز در مسیر عمومی کپی نشوند.

نصاب فاز ۳.۱ در صورت مشاهده جداسازی نادرست document root یا فایل PHP داخلی اضافه در `public/installer`، بررسی را بحرانی و نصب را متوقف می‌کند.

## اصل استقلال

نصاب باید بتواند حتی در شرایطی که Laravel boot نمی‌شود، فقط وضعیت محیط و آمادگی مرحله بعد را نشان دهد. این استقلال به معنی مجاز بودن اجرای SQL یا تغییر دیتابیس در این فاز نیست؛ چنین عملیاتی تا فاز ۳.۲ عمداً غیرفعال هستند.
