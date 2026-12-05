# Backup و Recovery — فازهای ۴.۳.۱ و ۴.۳.۲

## محدوده

این سند قرارداد فعلی snapshot، بازیابی و اجرای امن به‌روزرسانی Modular CMS را ثبت می‌کند. رابط کاربری نهایی خارج از این فاز است؛ موتور مستقل Updater از طریق سرویس قابل فراخوانی است.

## پیش‌شرط محیط

پیش از شروع backup، package دوباره با `ZipPackageValidator` بررسی می‌شود و `EnvironmentPreflight` باید از اتصال واقعی PDO ساخته شده باشد. این شواهد شامل MySQL، نسخه سرور، ساختار مورد انتظار و تمام رکوردهای معتبر `cms_schema_versions` است. state مرورگر یا Diagnostics cache قابل‌ویرایش منبع معتبر نیست.

## فرمت backup

هر backup در مسیر خصوصی با نام operation ذخیره می‌شود:

```text
<private-backup-root>/<operation-id>/
├── manifest.json
├── database.sql
└── files/<relative-project-path>
```

`manifest.json` شامل نسخه فرمت، product id، نسخه core/schema، operation id، زمان UTC، فایل‌ها، mode، ریشه فایل (`project` یا `document_root`)، اندازه و SHA-256 آن‌ها، فهرست `removable_files` برای فایل‌های جدید و metadata دیتابیس است. فایل‌های ریشه مستقل `public_html` در backup با فضای نام `__document_root__` ذخیره می‌شوند. `database.sql` با header مشخص، اندازه و SHA-256 ثبت می‌شود. backup موقت با پسوند `.part` ساخته و پس از health check با rename اتمیک نهایی می‌شود.

پیش از ایجاد فایل موقت، اندازه واقعی فایل‌های قابل snapshot و برآورد فضای دیتابیس بررسی می‌شود. ساختارهای پشتیبانی‌نشده مانند View و Trigger به‌صورت fail-closed رد می‌شوند تا backup ناقص تولید نشود.

در طول snapshot، `MaintenanceCoordinator` یک قفل فایل انحصاری، marker خصوصی و advisory lock MySQL ایجاد می‌کند. مسیرهای نوشتن هماهنگ‌شده باید از `beginWrite` یا `withWrite` استفاده کنند؛ در این حالت نوشتن فایل و دیتابیس تا پایان snapshot رد می‌شود.

اگر عملیات قبلاً به `ready` رسیده باشد، snapshot قبلی برای Apply قابل استفاده مستقیم نیست. پیش از هر تغییر، در همان Maintenance lease، صحت آن بررسی و حذف می‌شود و snapshot تازه از داده فعلی ساخته می‌شود؛ در نتیجه داده‌ای که بعداً توسط کاربر ثبت شده در Rollback از بین نمی‌رود.

## Snapshot دیتابیس

`PdoDatabaseBackup` فقط PDO MySQL را می‌پذیرد، نام دیتابیس را validate می‌کند و آن را با `SELECT DATABASE()` تطبیق می‌دهد. snapshot در transaction با isolation `REPEATABLE READ` تهیه می‌شود؛ ساختار جدول‌ها با `SHOW CREATE TABLE` و داده‌ها با مقداردهی امن PDO به SQL قابل‌بازیابی تبدیل می‌شوند. ردیف‌ها به‌صورت تدریجی و در batchهای محدود نوشته می‌شوند و مقدار کل dump در حافظه بارگذاری نمی‌شود. استفاده از SSH، `mysqldump` یا اجرای Laravel در زمان backup لازم نیست.

## وضعیت‌ها و شکست

- `backup_pending`: package معتبر است و منتظر snapshot است؛
- `ready`: snapshot کامل، Manifest اتمیک و health check موفق است؛
- `recovery_required`: backup ناقص یا شکست‌خورده است و باید کنترل‌شده بررسی شود؛
- `rolled_back`: Recovery دیتابیس و فایل‌های ثبت‌شده با موفقیت پایان یافته است.

در قطع فرایند، اجرای بعدی `recoverInterrupted` یک backup کامل و معتبر را فقط در صورتی به `ready` برمی‌گرداند که Manifest و operation id تطبیق داشته باشند؛ backup ناقص حذف و وضعیت `recovery_required` نگه داشته می‌شود.

## بازیابی

`RecoveryService` قبل از هر تغییری checksum، اندازه، root و pathهای Manifest، فضای موردنیاز و دیتابیس مقصد را بررسی می‌کند، قفل عملیات و Maintenance را می‌گیرد و سپس SQL backup و فایل‌های snapshotشده را برمی‌گرداند. SQL به‌صورت stream پردازش می‌شود. فایل‌های جدید فقط اگر هنوز دقیقاً با checksum ثبت‌شده مطابقت داشته باشند حذف می‌شوند؛ فایل تغییرکرده برای جلوگیری از حذف داده کاربر باعث توقف کنترل‌شده می‌شود. شکست یا قطع هر بخش به `recovery_required` ثبت می‌شود و همان backup معتبر امکان retry امن دارد؛ چون DDL MySQL کاملاً transaction-safe نیست، سیستم در وضعیت مبهم داده‌ای را حدس نمی‌زند یا پاک‌سازی مخرب انجام نمی‌دهد.

پیش از اجرای SQL package، Manifest و فایل‌های staging دوباره با امضای انتشار و checksum اعتبارسنجی می‌شوند. پس از جایگزینی و اجرای SQL، Health Check علاوه بر دیتابیس، نسخه canonical و SQL History، bootstrap واقعی Laravel را نیز اجرا می‌کند.

برای بازگردانی دقیق snapshot، `PdoDatabaseRestorer` ابتدا جدول‌های پایهٔ فعلی همان دیتابیس را حذف و سپس SQL stream کامل backup را اجرا می‌کند؛ بنابراین جدول یا داده‌ای که بعد از snapshot ایجاد شده باقی نمی‌ماند. این کار فقط پس از تطبیق نام دیتابیس، operation و checksum Manifest انجام می‌شود.

## محدودیت‌های این فاز

Apply release، migration نسخه‌دار، health check بعد از نصب و rollback عملیاتی در فاز ۴.۳.۲ اضافه شده‌اند. تست MySQL فقط از دیتابیس آزمایشی مستقل استفاده می‌کند و به `modular_cms_local`، `.env` یا APP_KEY اصلی دست نمی‌زند. نصب بسته واقعی روی محیط عملیاتی و رابط پنل همچنان خارج از محدوده است.
