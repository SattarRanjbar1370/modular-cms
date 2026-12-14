# تنظیمات و مدیریت سیستم

فاز ۵.۶ رابط SPA را روی سرویس‌های موجود Settings، Module Registry، Health Status و VersionInfo قرار می‌دهد. مسیر `/admin?view=settings` تنظیمات تعریف‌شده در `CoreSettingsCatalog` را از `SettingsService` می‌خواند؛ اعتبارسنجی، cache invalidation و Audit همچنان فقط در سرویس انجام می‌شود.

## مسیرهای پنل

- `/admin?view=settings` — تنظیمات عمومی و خصوصی مجاز؛ مقدار خام تنظیمات حساس هرگز برگردانده نمی‌شود.
- `/admin?view=system` — سلامت هسته، نسخه و ماژول‌ها؛ فعال/غیرفعال‌کردن فقط با `system.manage` و بدون امکان خاموش‌کردن ماژول هسته.
- `/admin?view=updates` — وضعیت Updater، نسخه نصب‌شده، وضعیت عملیات، بکاپ/بازیابی و دکمه بررسی نسخه.

## Updater

رابط از مسیرهای زیر استفاده می‌کند:

- `GET /admin/system/updater` برای وضعیت امن و خلاصه عملیات؛
- `POST /admin/system/updater/check` برای کشف نسخه پایدار از GitHub Releases با `updates.view`، Allowlist دامنه و Cache خصوصی؛
- `GET /admin/system/summary` برای خلاصه‌ای که صفحه تنظیمات نیاز دارد و فقط با `settings.view` قابل مشاهده است.

کشف نسخه فقط metadata و changelog معتبر Manifest را نمایش می‌دهد و هیچ بسته‌ای را اجرا یا جایگزین نمی‌کند. Apply، Backup و Recovery واقعی همچنان از موتور مستقل `updater/` استفاده می‌کنند و اجرای آن‌ها نیازمند اعتبارسنجی مجدد بسته، بکاپ سالم، تأیید صریح و `updates.execute` است. در خطا یا قطع اینترنت، عملکرد اصلی CMS وابسته به پاسخ GitHub نیست.

وضعیت عملیات از فایل‌های خصوصی `storage/updater/operations` فقط با شناسه، وضعیت، زمان و وجود بکاپ خلاصه می‌شود؛ مسیر staging، package، backup، کلید امضا و secretها به HTTP داده نمی‌شوند. Cache و بکاپ خارج از Document Root قرار دارند و مسیرشان با متغیرهای `CMS_UPDATER_*` قابل تنظیم است.

توکن API هرگز در URL قرار نمی‌گیرد. راهنمای مصرف ربات‌ها در `docs/ROBOT_API.md` است.
