# معماری Updater — فازهای ۴.۱ تا ۴.۳.۱

## محدوده فعلی

پوشه `updater/` یک bootstrap و autoloader مستقل از Laravel دارد. فاز ۴.۲ دریافت online/offline، اعتبارسنجی Ed25519 و ZIP و staging خصوصی را اضافه می‌کند. فاز ۴.۳.۱ پشتیبان‌گیری و بازیابی کنترل‌شده را آماده می‌کند، اما هنوز apply، migration و جایگزینی فایل عملیاتی انجام نمی‌شود.

## اجزا

- `VersionCatalog`: خواندن منبع واحد نسخه از `config/version.php`؛
- `SemanticVersion`: مقایسه SemVer، prerelease و constraintهای محدود و قابل تست؛
- `ReleaseManifest`: قرارداد و اعتبارسنجی ساختار انتشار؛
- `PathValidator`: قرارداد مشترک مسیرهای Manifest، ZIP و staging با قواعد یکسان Windows/Linux؛
- `GitHubReleaseProvider`: دریافت release، Manifest و asset بسته از GitHub Releases، بدون اعتماد مستقیم به پاسخ؛
- `NativeHttpTransport` و `HostAllowlist`: HTTPS با TLS verification، دریافت جریانی، redirect محدود و دامنه‌های مجاز؛
- `FileReleaseCache`: Cache خارج از document root با نوشتن اتمیک و mode محدود؛
- `ReleaseDiscoveryService`: مقایسه نسخه نصب‌شده، سازگاری، stable/prerelease و جلوگیری از downgrade؛
- `PackageAcquisitionService`: مسیر online و offline مشترک، operation lock، state پایدار و خروجی `backup_pending`؛
- `Ed25519SignatureVerifier` و `TrustStore`: اعتبارسنجی رمزنگاری‌شده با کلید محلی؛
- `ZipPackageValidator` و `ProtectedPathPolicy`: بررسی ZIP bomb/Zip Slip، استخراج جریانی و حفاظت مسیرهای محلی؛
- `UpdateStateMachine`: وضعیت‌ها و انتقال‌های مجاز برای مراحل کشف و مراحل آینده؛
- `AuditLogger`: قرارداد ثبت رویداد بدون قرار دادن token، secret یا بدنه پاسخ در metadata.
- `EnvironmentPreflight`: شواهد immutable از preflight واقعی دیتابیس که نسخه Schema، نوع/نسخه سرور، ساختار و معتبر بودن کامل SQL history را قبل از پذیرش package تأیید می‌کند.
- `UpdaterEnvironmentPreflightFactory`: اتصال قرارداد Updater به `DatabasePreflight`، `SchemaContract` و `cms_schema_versions` موجود؛ داده browser یا state قابل‌ویرایش منبع این شواهد نیست.
- `DocumentRootResolver`: تشخیص Document Root واقعی و پشتیبانی صریح از `public/`، `public_html/` داخل پروژه و ساختار cPanel با `public_html/` مستقل.
- `ProtectedPathPolicy`: حفاظت غیرقابل‌کاهش از `.env`، storage، media، theme، state، staging و backup؛ Manifest نمی‌تواند این فهرست را ضعیف کند.
- `BackupService` و `PdoDatabaseBackup`: snapshot فایل‌های ضروری و دیتابیس MySQL با PDO، transaction با isolation `REPEATABLE READ`، Manifest خصوصی و SHA-256.
- `BackupHealthChecker`: بررسی مجدد Manifest، اندازه و checksum همه فایل‌ها و header فرمت SQL پیش از آماده اعلام‌کردن backup.
- `RecoveryService`، `FileRecovery` و `PdoDatabaseRestorer`: بازیابی فقط از backup معتبر، با lock مشترک و ثبت وضعیت `recovery_required` در صورت شکست.

در production مسیر Cache باید به `storage` خصوصی یا مسیر خارج از document root تنظیم شود. `public/` هرگز محل state، cache، backup یا release staging نیست. ساختار برای استفاده آینده پنل مدیریت طراحی شده، اما در این فاز route یا API جدیدی برای اجرای update اضافه نشده است.

## State Machine

همه وضعیت‌های `idle`، `checking`، `update_available`، `receiving_upload`، `downloading`، `verifying`، `backup_pending`، `ready`، `applying`، `health_check`، `completed`، `failed`، `recovery_required` و `rolled_back` تعریف شده‌اند. فاز ۴.۱ مسیر کشف و فاز ۴.۲ مسیرهای `update_available -> downloading -> verifying -> backup_pending` و `idle -> receiving_upload -> verifying -> backup_pending` را فعال می‌کنند. در فاز ۴.۳.۱، `backup_pending -> ready` فقط پس از snapshot کامل، Manifest اتمیک و health check موفق مجاز است؛ بازیابی از `ready -> recovery_required -> rolled_back` انجام می‌شود. هیچ مسیر `ready -> applying` در این فاز اجرا نمی‌شود.

## Provider و کارکرد آفلاین

Provider از transport تزریق‌شده استفاده می‌کند و تست‌ها با پاسخ fake اجرا می‌شوند. خطای شبکه یا timeout فقط نتیجه کشف را `failed` می‌کند و عملکرد سایت را تغییر نمی‌دهد. Cache معتبر امکان نمایش آخرین نتیجه را بدون اتصال جدید فراهم می‌کند؛ Cache نامعتبر حذف و دوباره از Provider دریافت می‌شود.

`PackageAcquisitionService` بدون نسخه واقعی دیتابیس و `EnvironmentPreflight` معتبر، package را به `backup_pending` منتقل نمی‌کند. این preflight باید از قراردادهای موجود Installer و `cms_schema_versions` ساخته شود و از ورودی مرورگر یا Manifest قابل استخراج نیست.

## Backup و Recovery در فاز ۴.۳.۱

Backup در مسیر خصوصی خارج از Document Root ساخته می‌شود. فایل‌ها ابتدا داخل دایرکتوری موقت با نام تصادفی نوشته می‌شوند و پس از تولید `manifest.json` و تأیید checksum به نام operation منتقل می‌شوند. state فقط پس از این انتقال به `ready` می‌رسد و مسیر backup در state با mode محدود ثبت می‌شود.

پشتیبان دیتابیس با PDO و بدون `mysqldump` تولید می‌شود. اتصال باید MySQL باشد و نام دیتابیس درخواست‌شده با `SELECT DATABASE()` تطبیق داده می‌شود. snapshot در transaction با isolation `REPEATABLE READ` گرفته می‌شود و شکست نوشتن، checksum یا commit فایل ناقص را پاک و operation را `recovery_required` می‌کند.

بازیابی قبل از اجرا Manifest و checksum را دوباره بررسی می‌کند، فقط backup دارای operation id مطابق و مسیر خصوصی را می‌پذیرد، سپس دیتابیس و فایل‌های ثبت‌شده را برمی‌گرداند. چون DDL در MySQL کاملاً قابل rollback نیست، هر شکست در حین بازیابی به `recovery_required` گزارش می‌شود و عملیات خودکار مخرب یا حذف داده خارج از backup انجام نمی‌شود.
