# معماری Updater — فاز ۴.۱

## محدوده فعلی

پوشه `updater/` یک bootstrap و autoloader مستقل از Laravel دارد. این فاز فقط قراردادهای نسخه، Manifest، Provider، Cache و State Machine و کشف metadata را فراهم می‌کند. هیچ archive دانلود یا اجرا و هیچ فایل عملیاتی CMS جایگزین نمی‌شود.

## اجزا

- `VersionCatalog`: خواندن منبع واحد نسخه از `config/version.php`؛
- `SemanticVersion`: مقایسه SemVer، prerelease و constraintهای محدود و قابل تست؛
- `ReleaseManifest`: قرارداد و اعتبارسنجی ساختار انتشار؛
- `GitHubReleaseProvider`: دریافت release و Manifest از GitHub Releases، بدون اعتماد مستقیم به پاسخ؛
- `NativeHttpTransport` و `HostAllowlist`: HTTPS، دامنه‌های مجاز، عدم redirect و محدودیت اندازه پاسخ؛
- `FileReleaseCache`: Cache خارج از document root با نوشتن اتمیک و mode محدود؛
- `ReleaseDiscoveryService`: مقایسه نسخه نصب‌شده، سازگاری، stable/prerelease و جلوگیری از downgrade؛
- `UpdateStateMachine`: وضعیت‌ها و انتقال‌های مجاز برای مراحل کشف و مراحل آینده؛
- `AuditLogger`: قرارداد ثبت رویداد بدون قرار دادن token، secret یا بدنه پاسخ در metadata.

در production مسیر Cache باید به `storage` خصوصی یا مسیر خارج از document root تنظیم شود. `public/` هرگز محل state، cache، backup یا release staging نیست. ساختار برای استفاده آینده پنل مدیریت طراحی شده، اما در این فاز route یا API جدیدی برای اجرای update اضافه نشده است.

## State Machine

همه وضعیت‌های `idle`، `checking`، `update_available`، `downloading`، `verifying`، `backup_pending`، `ready`، `applying`، `health_check`، `completed`، `failed`، `recovery_required` و `rolled_back` تعریف شده‌اند. در فاز ۴.۱ فقط مسیر `idle -> checking -> idle|update_available|failed` فعال است؛ مسیرهای دریافت، backup، apply و rollback صرفاً قرارداد و مستندات آینده هستند.

## Provider و کارکرد آفلاین

Provider از transport تزریق‌شده استفاده می‌کند و تست‌ها با پاسخ fake اجرا می‌شوند. خطای شبکه یا timeout فقط نتیجه کشف را `failed` می‌کند و عملکرد سایت را تغییر نمی‌دهد. Cache معتبر امکان نمایش آخرین نتیجه را بدون اتصال جدید فراهم می‌کند؛ Cache نامعتبر حذف و دوباره از Provider دریافت می‌شود.
