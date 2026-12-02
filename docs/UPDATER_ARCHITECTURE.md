# معماری Updater — فازهای ۴.۱ و ۴.۲

## محدوده فعلی

پوشه `updater/` یک bootstrap و autoloader مستقل از Laravel دارد. فاز ۴.۲ دریافت online/offline، اعتبارسنجی Ed25519 و ZIP و staging خصوصی را اضافه می‌کند. هیچ archive اجرا و هیچ فایل عملیاتی CMS جایگزین نمی‌شود.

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
- `EnvironmentPreflight`: شواهد immutable از preflight واقعی دیتابیس که نسخه Schema و معتبر بودن کامل SQL history را قبل از پذیرش package تأیید می‌کند.

در production مسیر Cache باید به `storage` خصوصی یا مسیر خارج از document root تنظیم شود. `public/` هرگز محل state، cache، backup یا release staging نیست. ساختار برای استفاده آینده پنل مدیریت طراحی شده، اما در این فاز route یا API جدیدی برای اجرای update اضافه نشده است.

## State Machine

همه وضعیت‌های `idle`، `checking`، `update_available`، `receiving_upload`، `downloading`، `verifying`، `backup_pending`، `ready`، `applying`، `health_check`، `completed`، `failed`، `recovery_required` و `rolled_back` تعریف شده‌اند. فاز ۴.۱ مسیر کشف و فاز ۴.۲ مسیرهای `update_available -> downloading -> verifying -> backup_pending` و `idle -> receiving_upload -> verifying -> backup_pending` را فعال می‌کنند. `backup_pending` فقط آماده‌بودن package تأییدشده را نشان می‌دهد و به معنی backup یا نصب نیست.

## Provider و کارکرد آفلاین

Provider از transport تزریق‌شده استفاده می‌کند و تست‌ها با پاسخ fake اجرا می‌شوند. خطای شبکه یا timeout فقط نتیجه کشف را `failed` می‌کند و عملکرد سایت را تغییر نمی‌دهد. Cache معتبر امکان نمایش آخرین نتیجه را بدون اتصال جدید فراهم می‌کند؛ Cache نامعتبر حذف و دوباره از Provider دریافت می‌شود.

`PackageAcquisitionService` بدون نسخه واقعی دیتابیس و `EnvironmentPreflight` معتبر، package را به `backup_pending` منتقل نمی‌کند. این preflight باید از قراردادهای موجود Installer و `cms_schema_versions` ساخته شود و از ورودی مرورگر یا Manifest قابل استخراج نیست.
