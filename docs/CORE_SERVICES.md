# Core Services

## قراردادهای پایدار

قراردادهای حداقلی هسته در `app/Contracts/Core` قرار دارند تا ماژول‌های آینده به پیاده‌سازی Laravel وابسته نشوند:

| قرارداد | پیاده‌سازی فعلی | مسئولیت |
| --- | --- | --- |
| `SiteConfiguration` | `SiteConfigurationService` | خواندن public configuration برای سایت |
| `ModuleRegistry` | `ModuleRegistryService` | ثبت، مشاهده و فعال/غیرفعال‌سازی ماژول‌ها |
| `EventDispatcher` | `LaravelEventDispatcher` | اتصال به Laravel Events |
| `AuditLogger` | `AuditLogService` | اتصال سرویس‌ها به Audit Log موجود |
| `VersionInfo` | `CmsVersionService` | نام و نسخه هسته |
| `HealthStatus` | `HealthStatusService` | وضعیت حداقلی application و database |

`AdminChangeFeedService` یک سرویس داخلی برای خواندن تغییرات پنل است که روی `AuditLogService` و جدول `audit_logs` موجود سوار می‌شود. این سرویس با Cursor ترتیبی، دامنه‌ها را براساس مجوز مؤثر actor فیلتر می‌کند و payload منابع را منتشر نمی‌کند؛ بنابراین برای رویدادهای پنل جدول یا Event Bus موازی ایجاد نشده است.

Bindingها در `AppServiceProvider` ثبت شده‌اند و از Container استاندارد Laravel استفاده می‌کنند. زیرساخت موازی برای Event، Cache یا Logging ساخته نشده است.

## Module Registry

رجیستری ماژول در فاز ۲.۴ manifest اعلانی، dependency، حداقل نسخه هسته، permissionها، تنظیمات، service/event metadata و health status را نگه‌داری می‌کند. ماژول‌های Core قابل غیرفعال‌سازی نیستند و وابستگی‌های فعال هنگام enable/disable بررسی می‌شوند. نصب package، اجرای provider یا کد خارجی و UI مدیریت ماژول‌ها همچنان پیاده‌سازی نشده‌اند.

قراردادهای آینده Media، Comments، Messages، Theme و Visitor Analytics در `app/Contracts/Modules` قرار دارند. این قراردادها فقط مرز Service و داده را تعریف می‌کنند و تا زمان فاز مربوط هیچ جدول یا implementation اجباری ایجاد نمی‌کنند.

## رویداد تنظیمات

پس از تغییر موفق تنظیم، رویداد `App\Events\SettingChanged` شامل کلید، actor و hash تغییر dispatch می‌شود. مقدار خام تنظیم، به‌خصوص برای sensitive settings، وارد رویداد نمی‌شود.

## Health Status

`HealthStatus` برای مصرف داخلی diagnostics آینده است. خروجی فعلی فقط وضعیت کلی و نتیجه عمومی application/database را دارد و اطلاعات اتصال، مسیر فایل یا جزئیات سرور را افشا نمی‌کند.

## Live Admin Updates

Endpointهای `/admin/changes` و `/api/v1/admin/changes` از `AdminChangeFeedService` استفاده می‌کنند. Polling سمت مرورگر با توجه به فعالیت کاربر، وضعیت visibility تب، شبکه و خطای سرور زمان‌بندی می‌شود؛ هنگام وجود فرم تغییرکرده، Loader موضعی اجرا نمی‌شود تا draft بازنویسی نشود. جزئیات در [LIVE_ADMIN_UPDATES.md](LIVE_ADMIN_UPDATES.md) ثبت شده است.
