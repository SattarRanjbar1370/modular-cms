# معماری پیشنهادی

## نمای کلی

پروژه از چهار سطح جدا تشکیل می‌شود:

1. Runtime Laravel: هسته CMS و درخواست‌های عادی سایت؛
2. Site Package: قالب، تنظیمات و محتوای اختصاصی هر نصب؛
3. Control Plane مستقل: installer، updater، recovery، backup و diagnostics؛
4. Release/Database Contract: manifest، signature و SQLهای نسخه‌دار.

## ماژول‌ها

- CMS Core: lifecycle، config، event، logging، version و قراردادهای پایدار؛
- Admin Panel: احراز هویت، کاربران، نقش‌ها، permissionها، dashboard و audit؛
- Content: pages، posts، categories، statuses و revisions؛
- Media: فایل، تصویر، metadata، storage و reference؛
- Theme Engine: manifest، فعال‌سازی، preview، تنظیمات و compatibility؛

## منابع اجرایی رابط

فایل‌های اجرایی رابط مدیریت، شامل CSS، JavaScript، فونت و آیکن، از `public/admin-assets` و منابع محلی پروژه بارگیری می‌شوند. نمایش و عملکرد پنل به CDN، سرویس خارجی یا بارگیری runtime کتابخانه از اینترنت وابسته نیست.
- Installer: تشخیص محیط، ساخت schema، ایجاد نخستین owner و ثبت نصب؛
- Updater: دریافت/اعتبارسنجی بسته، قفل، backup، migration و commit؛
- Recovery: تشخیص failure و بازگرداندن آخرین نسخه سالم؛
- Backup: snapshot دیتابیس، فایل‌های کاربر و manifest قابل بازیابی؛
- Diagnostics: بررسی نسخه PHP، extensionها، دسترسی پوشه‌ها، DB، فضای دیسک و وضعیت آخرین عملیات.

## هویت و control plane

فاز ۲.۱ دو هویت مستقل ولی یک موتور authorization دارد:

- User با Laravel session guard برای انسان؛
- Agent با API token hash‌شده برای ربات/سرویس.

مالک نصب فقط User است و در site_owners به‌صورت singleton نگهداری می‌شود. role و permissionهای هر دو هویت از PermissionCatalog ثبت می‌شوند، اما credentialها مشترک نیستند. Gate، middleware و service layer همگی به AuthorizationService متصل‌اند؛ token فقط سقف دسترسی حساب را محدود می‌کند.

## مرز داده و کد

CMS code -> قابل تعویض در release
Theme package -> مستقل و قابل فعال/غیرفعال شدن
Content/media -> خارج از archive هسته و ماندگار
Site settings -> در DB و فایل config محافظت‌شده، بدون overwrite ناخواسته
Backups -> خارج از public root

هر release باید فهرست فایل‌های مجاز برای overwrite داشته باشد. مسیرهای storage/app/public، media، themeهای نصب‌شده، backupها و secretهای محیطی به‌صورت پیش‌فرض خارج از آن فهرست هستند.

## استقرار ترجیحی

/home/account/
  cms/                  # کل پروژه و vendor؛ خارج از public_html
  cms-data/             # media، backup و فایل‌های runtime
  public_html/
    index.php           # entry point کنترل‌شده
    build/              # assetهای عمومی

در هاست بدون symlink، installer باید فقط فایل‌های public لازم را در public_html قرار دهد و با ruleهای وب از دسترسی مستقیم به app، config، database، .env، vendor و backup جلوگیری کند. اگر این جداسازی قابل تضمین نباشد، نصب نباید موفق اعلام شود.

## مسیر درخواست

public entry point -> Laravel bootstrap -> CMS Core -> Admin/Content/Theme

API هویت از /api/v1 شروع می‌شود و با API token احراز می‌شود. هر request شناسه request دارد و eventهای امنیتی actor، نتیجه و metadata پاک‌سازی‌شده را ثبت می‌کنند.

installer و updater از این مسیر مستقل‌اند و در صورت شکست bootstrap نیز باید بتوانند diagnostics و recovery محدود را اجرا کنند.

## Bootstrap مستقل فاز ۳.۱

نصاب مستقل در `installer/` قرار دارد و با autoloader محدود خودش اجرا می‌شود. ورودی عمومی فقط `public/installer/index.php` است؛ state، session، lock و hash Setup Token در `storage/installer` خارج از public نگه‌داری می‌شوند. این بخش عمداً Laravel و دیتابیس را boot نمی‌کند تا بتواند خرابی محیط یا bootstrap اصلی را گزارش کند.

فاز ۳.۱ فقط Diagnostics محیط، احراز اپراتور با Setup Token و state اولیه را فراهم می‌کند. اتصال MySQL، اجرای SQL نسخه‌دار، ساخت owner، backup، recovery و updater به فازهای بعد موکول شده‌اند.

## تصمیم‌های فاز اول و ۲.۱

- MySQL/MariaDB به‌عنوان datastore اصلی؛
- SQLهای نسخه‌دار به‌عنوان قرارداد installer؛
- Laravel migration برای توسعه محلی و تست، نه شرط اجرای production updater؛
- packageهای قالب خارج از namespace و release هسته؛
- lock فایل/DB با timeout، owner و heartbeat؛
- انتشار فقط با manifest، checksum و امضای دیجیتال معتبر؛
- هیچ seeder یا migration هویت، owner/password/token پیش‌فرض ایجاد نمی‌کند؛
- مدیریت محتوای واقعی، UI نهایی و installer/updater در فازهای بعدی هستند.

## مدیریت محتوای فاز ۲.۳

مدل‌های `Post` و `Page` به قالب یا تنظیمات مرکزی وابسته نیستند. `Category` و `Tag` با روابط مستقل نگه‌داری می‌شوند و `ContentService` مرز واحد عملیات، authorization، validation، sanitization، revision و audit است. `ContentAuthorizationService` برای Human و Agent از همان AuthorizationService هویت استفاده می‌کند.

نسخه منتشرشده در snapshot رکورد محتوا نگه‌داری می‌شود؛ بنابراین تغییر کد هسته یا آماده‌سازی draft به بازنویسی محتوای عمومی منجر نمی‌شود. `ContentPresenter` داده API و داده public را جدا می‌کند. Public فقط slug موجود در snapshot را می‌پذیرد؛ URL قبلی پس از انتشار slug جدید طبق سیاست این فاز 404 است.

## زیرساخت مشترک فاز ۲.۲

هسته مشترک شامل `SettingsService`، قراردادهای Core، Module Registry، رویداد `SettingChanged`، اتصال Audit، اطلاعات نسخه و Health Status است. تنظیمات public/private در دیتابیس مستقل از قالب و محتوا ذخیره می‌شوند. Cache فقط برای خواندن تنظیمات public استفاده می‌شود و با تغییر مقدار invalidate می‌گردد.

API تنظیمات از `/api/v1/settings` شروع می‌شود و همان AuthorizationService مرحله ۲.۱ را در middleware و service layer استفاده می‌کند. تنظیمات قالب همچنان ساخته نشده‌اند؛ مدیریت محتوای پایه در فاز ۲.۳ اضافه شده است.

## یکپارچه‌سازی هسته فاز ۲.۴

Module Registry یک manifest اعلانی و بدون اجرای کد خارجی نگه‌داری می‌کند. Core moduleها قابل غیرفعال‌سازی نیستند و dependency/compatibility پیش از فعال‌سازی بررسی می‌شود. قراردادهای Media، Comments، Messages، Theme و Visitor Analytics در namespace مستقل قرار دارند تا ماژول‌های آینده بدون وابستگی مستقیم به مدل‌های هسته متصل شوند.

قالب فقط context منتشرشده و عمومی دریافت می‌کند و به draft، token، secret یا private settings دسترسی ندارد. آمار بازدید در این فاز فعال نیست و هیچ collector یا جدول اضافی ایجاد نشده است.
