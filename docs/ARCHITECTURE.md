# معماری پیشنهادی

## نمای کلی

پروژه از چهار سطح جدا تشکیل می‌شود:

1. **Runtime Laravel**: هسته CMS و درخواست‌های عادی سایت؛
2. **Site Package**: قالب، تنظیمات و محتوای اختصاصی هر نصب؛
3. **Control Plane مستقل**: installer، updater، recovery، backup و diagnostics؛
4. **Release/Database Contract**: manifest، signature و SQLهای نسخه‌دار.

## ماژول‌ها

- `CMS Core`: lifecycle، config، event، logging، version و قراردادهای پایدار؛
- `Admin Panel`: احراز هویت، کاربران، نقش‌ها، permissionها، dashboard و audit؛
- `Content`: pages، posts، categories، statuses و revisions؛
- `Media`: فایل، تصویر، metadata، storage و reference؛
- `Theme Engine`: manifest، فعال‌سازی، preview، تنظیمات و compatibility؛
- `Installer`: تشخیص محیط، ساخت schema، ایجاد administrator و ثبت نصب؛
- `Updater`: دریافت/اعتبارسنجی بسته، قفل، backup، migration و commit؛
- `Recovery`: تشخیص failure و بازگرداندن آخرین نسخه سالم؛
- `Backup`: snapshot دیتابیس، فایل‌های کاربر و manifest قابل بازیابی؛
- `Diagnostics`: بررسی نسخه PHP، extensionها، دسترسی پوشه‌ها، DB، فضای دیسک و وضعیت آخرین عملیات.

## مرز داده و کد

```
CMS code        -> قابل تعویض در release
Theme package   -> مستقل و قابل فعال/غیرفعال شدن
Content/media   -> خارج از archive هسته و ماندگار
Site settings   -> در DB و فایل config محافظت‌شده، بدون overwrite ناخواسته
Backups         -> خارج از public root
```

هر release باید فهرست فایل‌های مجاز برای overwrite داشته باشد. مسیرهای `storage/app/public`، media، themeهای نصب‌شده، backupها و secretهای محیطی به‌صورت پیش‌فرض خارج از آن فهرست هستند.

## استقرار ترجیحی

```
/home/account/
  cms/                  # کل پروژه و vendor؛ خارج از public_html
  cms-data/             # media، backup و فایل‌های runtime
  public_html/
    index.php           # entry point کنترل‌شده
    build/              # assetهای عمومی
```

در هاست بدون symlink، installer باید فقط فایل‌های public لازم را در `public_html` قرار دهد و با ruleهای وب از دسترسی مستقیم به `app`، `config`، `database`، `.env`، `vendor` و backup جلوگیری کند. اگر این جداسازی قابل تضمین نباشد، نصب نباید موفق اعلام شود.

## مسیر درخواست

`public entry point -> Laravel bootstrap -> CMS Core -> Admin/Content/Theme`

installer و updater از این مسیر مستقل‌اند و در صورت شکست bootstrap نیز باید بتوانند diagnostics و recovery محدود را اجرا کنند.

## تصمیم‌های فاز اول

- MySQL/MariaDB به‌عنوان datastore اصلی؛
- SQLهای نسخه‌دار به‌عنوان قرارداد installer؛
- Laravel migration برای توسعه محلی و تست، نه شرط اجرای production updater؛
- packageهای قالب خارج از namespace و release هسته؛
- lock فایل/DB با timeout، owner و heartbeat؛
- انتشار فقط با manifest، checksum و امضای دیجیتال معتبر.
