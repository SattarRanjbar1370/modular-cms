# ممیزی پروژه مرجع

تاریخ ممیزی: 2026-12-01

مسیر مرجع: `D:\project\sattarranjbar.ir\sattar-v2`

این ممیزی فقط خواندنی انجام شد و هیچ فایلی در پروژه مرجع تغییر نکرد. وضعیت Git مرجع هنگام بررسی clean نبود و تغییرات موجود در `boost.json`، `composer.lock` و `tests/Feature/AppSyncV2Test.php` دست‌نخورده باقی ماند.

## خلاصه ساختار موجود

- Laravel 13 با PHP `^8.3` و Composer؛
- Blade برای صفحات عمومی و پنل مدیریت؛
- کنترلرهای سفارشی در `app/Http/Controllers`؛
- Repositoryهای سبک مبتنی بر `DB` در `app/Repositories`؛
- دو مدل اصلی `User` و `AppRelease`، در کنار استفاده مستقیم از جدول‌ها؛
- middleware سفارشی برای session سایت، احراز هویت API و نقش مدیر؛
- assetها و uploadها داخل `public/assets`؛
- جدول‌های legacy سایت مستقیماً استفاده می‌شوند و migration بازسازی آن‌ها وجود ندارد؛
- migrationهای جدید عمدتاً مربوط به اپ شخصی، همگام‌سازی، journal، goals و releaseهای APK هستند؛
- مستندات و SQLهای مخصوص app در `docs/` وجود دارد.

## بخش‌های قابل استفاده مجدد

| بخش | ارزش استفاده | شرط استفاده مجدد |
| --- | --- | --- |
| ساختار استاندارد Laravel و Blade | پایه مناسب برای هسته | حذف وابستگی به سایت و ساده‌سازی bootstrap |
| Repositoryهای جدا از View | ایده جداسازی دسترسی داده | تبدیل به سرویس/Repository با قرارداد و تست روشن |
| layout و ناوبری پنل | تجربه عملی برای RTL و مدیریت | بازطراحی به ماژول Admin و permissionهای رسمی |
| اعتبارسنجی upload و نام‌گذاری تصادفی | الگوی مفید | انتقال به Media service با storage غیرعمومی و MIME واقعی |
| ثبت آمار بازدید | نیاز محصول جدید را پوشش می‌دهد | حداقل‌سازی داده IP، retention و privacy policy |
| کنترل hash، مسیر فایل و lock در انتشار APK | الگوی اولیه برای release | بازطراحی کامل برای امضای بسته CMS و rollback اتمیک |
| تست‌های سازگاری و audit داده | ایده مناسب برای diagnostics | انتقال به تست‌های مستقل و بدون داده خصوصی |

## بخش‌هایی که نباید منتقل شوند

- `GoalController`، `JournalController` و تمام جدول‌های `app_*` مرتبط با اپ شخصی؛
- `AppSyncController`، sessionهای اپ و منطق offline/local-first؛
- release و deploy مربوط به APK؛
- داده، upload، backup SQL، `.env`، فایل‌های خصوصی و تنظیمات دامنه؛
- routeهای legacy و migrationهای اختصاصی سایت، مگر به‌عنوان adapter اختیاری؛
- تاریخچه Git مرجع و remote آن؛
- وابستگی‌ها و assetهایی که برای CMS عمومی ضروری نیستند.

## ریسک‌های معماری و امنیتی شناسایی‌شده

1. احراز هویت وب با کلیدهای session دستی (`admin_logged_in`، `admin_id` و `admin_role`) انجام می‌شود و از guard/policy استاندارد Laravel استفاده نمی‌کند.
2. کنترل نقش در چند کنترلر تکرار شده است؛ ماتریس permission مستقل وجود ندارد.
3. legacy tableها مستند و نسخه‌بندی‌شده به شکل CMS عمومی نیستند؛ بنابراین migrationهای آن‌ها قابل انتقال مستقیم نیست.
4. uploadها در `public/assets/uploads` قرار می‌گیرند؛ برای CMS عمومی باید storage و سیاست انتشار فایل جداگانه طراحی شود.
5. بخشی از عملیات مدیریت با query parameter و الگوی قدیمی route انجام می‌شود؛ API و فرم‌های جدید باید command و authorization روشن داشته باشند.
6. آمار با IP و user agent کار می‌کند؛ retention، ناشناس‌سازی و اطلاع‌رسانی حریم خصوصی باید در محصول جدید تعیین شود.
7. قابلیت update موجود برای release برنامه موبایل است، نه updater هسته CMS؛ bearer token و hash آن الگوی کافی برای امضای دیجیتال بسته CMS نیست.
8. پروژه مرجع شامل وابستگی‌ها و assetهای مربوط به اپ شخصی است و انتقال مستقیم آن سطح حمله و هزینه نگهداری را بالا می‌برد.

## احراز هویت و مدیریت

مرجع login سفارشی با `password_verify` و session regeneration دارد و نقش‌های `admin` و `author` را تشخیص می‌دهد. این منطق برای فهم نیازها مفید است، اما CMS جدید باید از user provider/guard استاندارد، policy یا permission service، rate limit، audit log، reset امن و session invalidation کامل استفاده کند.

## وابستگی و مجوز

فهرست Composer مرجع عمدتاً MIT است و تعدادی وابستگی BSD-3-Clause و Apache-2.0 دارد؛ بررسی دقیق نسخه‌ها باید هنگام هر release تکرار شود. TinyMCE همراه مرجع MIT و فونت Vazirmatn با OFL 1.1 اعلام شده‌اند. هر asset یا plugin جدید باید notice و مجوز خود را در release نگه دارد.

نتیجه: از الگوهای ساده و تجربه UI استفاده می‌شود، اما CMS Core، schema، auth، updater و storage از صفر و مستقل طراحی می‌شوند.
