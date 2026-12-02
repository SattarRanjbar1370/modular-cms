# معماری نصاب مستقل فازهای ۳.۱ تا ۳.۳

## هدف و مرز

در فازهای ۳.۱ تا ۳.۳ یک Control Plane مستقل برای bootstrap نصاب، Diagnostics محیط، اتصال PDO، اجرای SQL نسخه‌دار و تکمیل نصب اضافه شده است. این بخش عمداً به Laravel، `vendor/autoload.php`، Composer، Artisan یا Node.js وابسته نیست. provisioning مالک، تنظیمات اولیه و marker نهایی نیز در همین Control Plane انجام می‌شوند.

## مرز فایل‌ها

```text
installer/
  bootstrap.php             # bootstrap مستقل و autoloader محدود
  config.php                # تنظیمات غیرحساس نصاب
  bin/generate-setup-token.php
  src/
    Contracts/              # قراردادهای حداقلی Diagnostics
    Diagnostics/             # بررسی‌های محیط
    Database/                # اتصال، preflight و قفل MySQL
    Http/                    # application و routeهای نصاب
    Sql/                     # کاتالوگ، history و runner نسخه‌دار
    Security/                # token، session، rate limit و lock
    State/                   # state machine نصب
    Support/                 # مسیرها و ذخیره‌سازی اتمیک
public/installer/
  index.php                 # تنها entry point عمومی
  assets/installer.css
storage/installer/           # خارج از public؛ runtime محلی و production
  installed.marker           # فقط پس از تکمیل موفق نصب فعال می‌شود
  installation.pending.json  # journal خصوصی و بدون secret برای recovery
```

`public/installer/index.php` فقط bootstrap مستقل را فراخوانی می‌کند. فایل‌های داخلی `installer/src`، hash توکن، state، session و lock نباید داخل document root قابل دریافت باشند.

## مسیرهای lifecycle

- `GET /installer/`: ورود یا داشبورد کنترل‌شده؛
- `POST /installer/login`: بررسی Setup Token با CSRF و rate limit؛
- `POST /installer/diagnostics`: اجرای اتمیک Diagnostics با lock؛
- `POST /installer/database/test`: اتصال و preflight بدون اجرای SQL؛
- `POST /installer/database/run`: اجرای تأییدشده SQL نسخه‌دار؛
- `POST /installer/complete`: اعتبارسنجی تنظیمات، ایجاد نخستین مالک و تکمیل اتمیک flow؛
- `POST /installer/logout`: پایان نشست و حذف cookie.

state وضعیت‌های `not_started`، `diagnostics_running`، `diagnostics_failed`، `diagnostics_passed`، `database_pending`، `installation_in_progress`، `failed` و `installed` را ثبت می‌کند. `state.json` فقط برای recovery و نمایش وضعیت است و منبع مستقل تشخیص نصب نیست.

مسیرهای اتصال و اجرای SQL فقط پس از `diagnostics_passed` ادامه پیدا می‌کنند. session فقط برای نمایش نتیجه است و منبع تصمیم امنیتی نیست؛ سرور پیش از اتصال و اجرای SQL Diagnostics تازه اجرا می‌کند.

`installed.marker` منبع مستقل تشخیص نصب واقعی است. مقدار `installed` در `state.json` به‌تنهایی اعتبار امنیتی ندارد و نمی‌تواند یک نصب آزمایشی را قفل کند. marker فقط پس از تأیید Diagnostics، schema/history، ایجاد مالک، تنظیمات پایه، ثبت رویداد امنیتی و تأیید فایل `.env` ایجاد می‌شود.

در صورت شکست پس از ایجاد `.env` یا Owner، journal خصوصی با fingerprint ورودی، hash فایل محیط و شناسه مالک، بدون رمز عبور یا APP_KEY خام، امکان ادامه نصب را فراهم می‌کند. recovery مالک موجود را دوباره ایجاد یا رمز آن را تغییر نمی‌دهد.

پس از فعال‌شدن marker، هر failure در ابطال Setup Token یا پاک‌سازی journal نصب را از نظر امنیتی تکمیل‌شده و قفل‌شده نگه می‌دارد؛ retry نباید Owner یا APP_KEY جدید ایجاد کند.

## استقرار ترجیحی

در هاست اشتراکی، کل پروژه و `storage` باید خارج از `public_html` باشند و فقط محتوای `public/` در document root قرار گیرد. اگر مجبور به استفاده از wrapper عمومی هستیم، wrapper باید به مسیر private واقعی اشاره کند و کد داخلی، `.env`، `vendor` و state هرگز در مسیر عمومی کپی نشوند.

نصاب فاز ۳.۱ در صورت مشاهده جداسازی نادرست document root یا فایل PHP داخلی اضافه در `public/installer`، بررسی را بحرانی و نصب را متوقف می‌کند.

## اصل استقلال

نصاب باید بتواند حتی در شرایطی که Laravel boot نمی‌شود، وضعیت محیط و آمادگی دیتابیس را نشان دهد. اتصال و Runner در خود Control Plane انجام می‌شوند و پیش از هر تغییر، preflight و lock مستقل دارند.
