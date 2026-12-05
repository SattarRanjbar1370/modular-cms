# معماری Updater — فازهای ۴.۱ تا ۴.۴

## محدوده فعلی

پوشه `updater/` یک bootstrap و autoloader مستقل از Laravel دارد. فاز ۴.۲ دریافت online/offline، اعتبارسنجی Ed25519 و ZIP و staging خصوصی را اضافه می‌کند. فاز ۴.۳.۱ پشتیبان‌گیری و بازیابی کنترل‌شده و فاز ۴.۳.۲ اجرای Apply، Migration، Health Check و Rollback را تکمیل می‌کنند. فاز ۴.۴ پذیرش نهایی و سخت‌سازی همین مسیر را می‌بندد.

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
- `DatabaseUpdateEnvironmentPreflight`: اتصال قرارداد Updater به `DatabasePreflight`، `SchemaContract` و `cms_schema_versions` موجود؛ داده browser یا state قابل‌ویرایش منبع این شواهد نیست.
- `DocumentRootResolver`: تشخیص Document Root واقعی و پشتیبانی صریح از `public/`، `public_html/` داخل پروژه و ساختار cPanel با `public_html/` مستقل.
- `ProtectedPathPolicy`: حفاظت غیرقابل‌کاهش از `.env`، storage، media، theme، state، staging و backup؛ Manifest نمی‌تواند این فهرست را ضعیف کند.
- `BackupService` و `PdoDatabaseBackup`: snapshot فایل‌های ضروری و دیتابیس MySQL با PDO، transaction با isolation `REPEATABLE READ`، Manifest خصوصی و SHA-256.
- `BackupHealthChecker`: بررسی مجدد Manifest، اندازه و checksum همه فایل‌ها و header فرمت SQL پیش از آماده اعلام‌کردن backup.
- `RecoveryService`، `FileRecovery` و `PdoDatabaseRestorer`: بازیابی فقط از backup معتبر، با lock مشترک و ثبت وضعیت `recovery_required` در صورت شکست.
- `UpdateApplyService`: نگه‌داری یک‌پارچه operation lock و Maintenance از آغاز backup تا پایان Apply یا Rollback؛
- نوسازی backup در حالت `ready` پیش از Apply برای جلوگیری از Rollback با snapshot قدیمی؛
- `FilesystemFileApplier`: بررسی مجدد اندازه/checksum، جایگزینی اتمیک فایل، حذف کنترل‌شده فایل‌های منسوخ و نگاشت `public_html`؛
- `InstallerSchemaUpdateRunner`: اجرای SQL نسخه‌دار موجود با کاتالوگ ترکیبی هسته و package، بدون SSH، Composer یا Artisan؛
- `DatabaseUpdateEnvironmentPreflight` و `DefaultUpdateHealthChecker`: Diagnostics، اتصال واقعی، ساختار/History و نسخه canonical را پیش و پس از Apply اعتبارسنجی می‌کنند؛
- `BlockWritesDuringMaintenance`: مسیرهای نوشتن HTTP را با همان Maintenance lock هماهنگ می‌کند و در زمان Apply پاسخ 503 کنترل‌شده می‌دهد.
- Health Check نهایی با bootstrap واقعی Laravel و Kernel کنسول، علاوه بر بررسی دیتابیس، نسخه و SQL History؛

در production مسیر Cache باید به `storage` خصوصی یا مسیر خارج از document root تنظیم شود. `public/` هرگز محل state، cache، backup یا release staging نیست. این فاز رابط UI یا endpoint عمومی Apply اضافه نمی‌کند؛ caller مجاز از سرویس مستقل استفاده می‌کند.

## State Machine

همه وضعیت‌های `idle`، `checking`، `update_available`، `receiving_upload`، `downloading`، `verifying`، `backup_pending`، `ready`، `applying`، `health_check`، `completed`، `failed`، `recovery_required` و `rolled_back` تعریف شده‌اند. مسیر Apply از `backup_pending` با preflight و backup معتبر شروع می‌شود، به `applying` و `health_check` می‌رسد و فقط پس از موفقیت کامل `completed` می‌شود. هر شکست پس از backup به `recovery_required` و سپس `rolled_back` می‌رود؛ شکست Recovery همان وضعیت را حفظ می‌کند و Maintenance marker را باقی می‌گذارد تا retry کنترل‌شده انجام شود.

## Provider و کارکرد آفلاین

Provider از transport تزریق‌شده استفاده می‌کند و تست‌ها با پاسخ fake اجرا می‌شوند. خطای شبکه یا timeout فقط نتیجه کشف را `failed` می‌کند و عملکرد سایت را تغییر نمی‌دهد. Cache معتبر امکان نمایش آخرین نتیجه را بدون اتصال جدید فراهم می‌کند؛ Cache نامعتبر حذف و دوباره از Provider دریافت می‌شود.

`PackageAcquisitionService` بدون نسخه واقعی دیتابیس و `EnvironmentPreflight` معتبر، package را به `backup_pending` منتقل نمی‌کند. این preflight باید از قراردادهای موجود Installer و `cms_schema_versions` ساخته شود و از ورودی مرورگر یا Manifest قابل استخراج نیست.

## Backup و Recovery در فازهای ۴.۳.۱ و ۴.۳.۲

Backup در مسیر خصوصی خارج از Document Root ساخته می‌شود. فایل‌ها ابتدا داخل دایرکتوری موقت با نام تصادفی نوشته می‌شوند و پس از تولید `manifest.json` و تأیید checksum به نام operation منتقل می‌شوند. state فقط پس از این انتقال به `ready` می‌رسد و مسیر backup در state با mode محدود ثبت می‌شود.

پشتیبان دیتابیس با PDO و بدون `mysqldump` تولید می‌شود. اتصال باید MySQL باشد و نام دیتابیس درخواست‌شده با `SELECT DATABASE()` تطبیق داده می‌شود. snapshot در transaction با isolation `REPEATABLE READ` گرفته می‌شود و شکست نوشتن، checksum یا commit فایل ناقص را پاک و operation را `recovery_required` می‌کند.

بازیابی قبل از اجرا Manifest و checksum را دوباره بررسی می‌کند، فقط backup دارای operation id مطابق و مسیر خصوصی را می‌پذیرد، سپس دیتابیس و فایل‌های ثبت‌شده را برمی‌گرداند. چون DDL در MySQL کاملاً قابل rollback نیست، هر شکست در حین بازیابی به `recovery_required` گزارش می‌شود، Maintenance marker باقی می‌ماند و backup معتبر حذف نمی‌شود.

## Apply و Rollback در فاز ۴.۳.۲

`UpdateApplyService` ابتدا Diagnostics و preflight واقعی دیتابیس، SQL History، سازگاری Manifest و جلوگیری از downgrade را بررسی می‌کند. سپس با یک قفل عملیات و یک Maintenance lease مشترک، package را دوباره با امضای معتبر بررسی، backup را ایجاد و verify می‌کند. همان lease تا پایان جایگزینی فایل، اجرای SQL و Health Check نگه داشته می‌شود.

`FilesystemFileApplier` هر فایل را از staging خصوصی با size و SHA-256 تطبیق می‌دهد و با temporary file و rename جایگزین می‌کند. `.env`، storage، media، theme، state و backup تحت Protected Path Policy باقی می‌مانند. فایل‌های جدید و فایل‌های منسوخ در Backup Manifest ثبت می‌شوند تا Rollback فقط با تطبیق checksum و در مسیر مجاز آن‌ها را حذف یا برگرداند. مسیرهای `public/` و `public_html/` به Document Root واقعی نگاشت می‌شوند.

`InstallerSchemaUpdateRunner` از `SqlRunner` موجود استفاده می‌کند و برای package، کاتالوگ ترکیبی SQL نسخه‌های هسته و staging را می‌سازد. اجرای مجدد فقط نسخه‌های دارای checksum و postcondition معتبر را applied اعلام می‌کند. پس از Apply، نسخه canonical، اتصال دیتابیس، ساختار قابل‌شناسایی و History نسخه‌ها بررسی می‌شوند. هر failure به‌صورت خودکار با همان backup به Rollback می‌رود؛ اگر Recovery هم شکست بخورد، وضعیت `recovery_required` و Maintenance marker برای عملیات بعدی باقی می‌مانند.

## پذیرش نهایی فاز ۴.۴

اگر state عملیات `ready` باشد، Backup قدیمی مستقیماً برای Apply استفاده نمی‌شود. پس از گرفتن Maintenance، صحت آن بررسی و snapshot تازه از دیتابیس و فایل‌ها ایجاد می‌شود؛ تنها snapshot تازه برای Rollback ثبت می‌گردد. بسته نیز بلافاصله پیش از اجرای SQL دوباره اعتبارسنجی می‌شود.

Health Check با `vendor/autoload.php`، `bootstrap/app.php` و Console Kernel، اجرای واقعی bootstrap Laravel را تأیید می‌کند. تمام POST/PUT/PATCH/DELETEهای مسیر احراز هویت و فرمان انتشار محتوای زمان‌بندی‌شده در زمان Maintenance متوقف می‌شوند. تست پذیرش فقط سه مسیر موفق، شکست/Rollback و بازیابی پس از قطع عملیات را پوشش می‌دهد.
