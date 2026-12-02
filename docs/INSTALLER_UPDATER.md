# معماری نصب و به‌روزرسانی

## اهداف

- نصب اولیه با یک فایل PHP تحت وب؛
- دریافت release از GitHub Releases یا بسته آفلاین؛
- عدم نیاز به SSH، Composer، Node.js یا Artisan در هاست؛
- اجرای SQL نسخه‌دار و ثبت تاریخچه؛
- update یک‌کلیکی از پنل یا API خارجی امن؛
- recovery مستقل از boot شدن Laravel؛
- جلوگیری از اجرای هم‌زمان عملیات.

## بسته انتشار

قراردادهای فاز ۴.۱ در `docs/UPDATER_ARCHITECTURE.md` و `docs/RELEASE_MANIFEST.md` ثبت شده‌اند. منبع واحد نسخه‌های نصب‌شده `config/version.php` است و نباید با تنظیمات محیط یا داده دریافتی از GitHub جایگزین شود.

هر بسته شامل این اجزاست:

```text
release.zip
manifest.json
manifest.sig
checksums.txt
database/versions/*.sql
```

Manifest شامل version، minimum_php، minimum_cms، file allowlist، database versions، release URL، checksum، signing key id و زمان انتشار است. archive نباید `.env`، backup، media، theme اختصاصی، log، token یا فایل خارج از allowlist داشته باشد.

## اعتبارسنجی

1. دریافت فقط از HTTPS و با timeout/size limit؛
2. بررسی ساختار manifest و سازگاری نسخه؛
3. بررسی امضای دیجیتال با کلید عمومی مورد اعتماد؛
4. بررسی SHA-256 archive و فایل‌ها؛
5. جلوگیری از path traversal، symlink ناخواسته و فایل اجرایی در مسیر user data؛
6. بررسی فضای دیسک و permission قبل از شروع؛
7. رد نسخه downgrade مگر با فرمان recovery صریح.

NaCl/libsodium در صورت وجود ترجیح داده می‌شود. روی هاست فاقد extension لازم، installer باید وضعیت `unsupported` بدهد و ادعای اعتبارسنجی امضا نکند؛ fallback ناامن مجاز نیست.

در فاز ۴.۱ فقط discovery و اعتبارسنجی metadata انجام می‌شود. Provider به HTTPS و دامنه‌های allowlist شده محدود است، پاسخ‌ها cache می‌شوند و قطع اینترنت نباید عملکرد سایت را مختل کند. دانلود، استخراج، اجرای کد، backup و apply در این فاز فعال نیستند.

در فاز ۴.۲ دریافت online از assetهای GitHub به‌صورت جریانی و دریافت offline از upload خصوصی به یک موتور مشترک تحویل می‌شوند. Manifest با Ed25519 و Trust Store محلی، سپس ZIP با محدودیت حجم، مسیر، symlink، Zip Slip و checksum بررسی می‌شود. خروجی فقط staging خصوصی با وضعیت `backup_pending` است؛ نصب واقعی، SQL، backup و rollback در فاز ۴.۳ انجام می‌شوند.

## ترتیب update

```text
validate -> acquire lock -> backup -> stage -> verify
        -> maintenance gate -> apply code -> apply SQL
        -> health check -> commit -> release lock
```

هر مرحله نتیجه و error code مستقل دارد. فایل‌های هسته ابتدا در staging نوشته می‌شوند و سپس با rename اتمیک یا تعویض release pointer فعال می‌شوند. اگر تعویض اتمیک ممکن نباشد، محدودیت در diagnostics و گزارش ثبت می‌شود.

## قفل عملیات

قفل باید در DB یا فایل محافظت‌شده با owner، operation id، created_at، expires_at و heartbeat ذخیره شود. عملیات دوم باید به‌جای اجرای موازی، وضعیت عملیات اول را گزارش کند. lock stale فقط با بررسی مالک و زمان انقضا قابل آزادسازی است.

## Backup و recovery

قبل از تغییر، snapshot دیتابیس و فهرست فایل‌های درگیر ساخته می‌شود. backup خارج از public root، با checksum و retention نگهداری می‌شود. rollback باید بتواند کد را به release قبلی برگرداند و برای schema فقط از migrationهای reversible یا restore backup استفاده کند.

## API خارجی

API update باید endpoint محدود، HTTPS، کلید اختصاصی هر نصب، timestamp/nonce، idempotency key، rate limit و audit log داشته باشد. کلید خام ذخیره نمی‌شود؛ فقط hash قابل مقایسه نگه‌داری می‌شود. API صرفاً فرمان شروع/بررسی وضعیت می‌دهد و نباید بدون همان validationهای پنل مسیر ویژه‌ای برای نصب باز کند.

## محدودیت هاست اشتراکی

در نصب، نبودن symlink، `proc_open`، cron، `sodium`، write permission، فضای کافی، timeout کوتاه و محدودیت `upload_max_filesize` باید تشخیص داده شود. هیچ فایل حساس نباید صرفاً با اتکا به deny rule قابل حفاظت باشد؛ محل خارج از document root راه‌حل ترجیحی است.
