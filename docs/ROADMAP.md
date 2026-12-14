# نقشه راه

## فاز ۱ — تحلیل، معماری و زیرساخت اولیه

وضعیت: تکمیل‌شده و آماده بررسی کاربر.

## فاز ۲.۱ — هویت، کاربران و مدیریت دسترسی‌ها

وضعیت: تکمیل این مرحله در همین commit series.

- Human/Agent identity؛
- owner singleton و انتقال امن؛
- authentication، TOTP، password broker و session management؛
- RBAC، permission catalog، token و API versioning؛
- security/audit event، migration/SQL parity و CI MySQL.

## فاز ۲.۲ — زیرساخت مشترک و تنظیمات

وضعیت: تکمیل این مرحله در همین commit series.

- Settings Service مرکزی و تنظیمات public/private؛
- validation نوع، default، namespace، encryption و cache invalidation؛
- تاریخچه تغییرات و اتصال Audit/Event؛
- قراردادهای Site Configuration، Module Registry، Version و Health؛
- API نسخه‌دار تنظیمات و صفحه وضعیت اولیه Modular CMS؛
- Migration و SQL نسخه 0002 بدون تغییر SQL هویت نسخه 0001.

## فاز ۲.۳ — مدیریت محتوا

وضعیت: پیاده‌سازی‌شده و آماده بررسی کاربر.

- مطالب و صفحات مستقل از قالب؛
- دسته‌بندی و برچسب؛
- وضعیت‌های draft، review، approved، scheduled، published و archived؛
- revision، snapshot منتشرشده، optimistic locking و idempotency؛
- API `/api/v1`، مسیر public نمونه، sanitization و مجوزهای granular؛
- migration/SQL نسخه 0003 و تست SQLite/MySQL.

مدیریت رسانه، نظرات، پیام‌ها، قالب، Installer و Updater خارج از این مرحله هستند.

## فاز ۲.۴ — تکمیل و یکپارچه‌سازی هسته

وضعیت: تکمیل‌شده و آماده بررسی کاربر.

- Module Registry با manifest، dependency، compatibility و health؛
- قراردادهای Media، Comments، Messages، Theme و Visitor Analytics بدون implementation اجرایی؛
- استاندارد API، OpenAPI اولیه و مستندات آمادگی Installer؛
- بررسی امنیت HTML تو‌در‌تو و تست یکپارچگی هسته؛
- SQL نسخه 0005 برای metadata رجیستری ماژول.

## فاز ۳.۱ — Bootstrap مستقل و Diagnostics محیط

وضعیت: پیاده‌سازی‌شده و آماده بررسی کاربر.

- bootstrap مستقل بدون Laravel و vendor؛
- Setup Token، نشست امن، CSRF، rate limit و lock؛
- بررسی نسخه PHP، extensionها، crypto، filesystem، document root، public exposure و محدودیت‌های PHP؛
- صفحه مستقل نصاب با وضعیت‌های اولیه و نمایش نتایج پس از احراز؛
- بدون اتصال یا تغییر دیتابیس.

## فاز ۳.۲ — اتصال دیتابیس و SQL Runner

وضعیت: تکمیل‌شده و آماده بررسی کاربر.

- اتصال مستقل PDO و preflight ایمن MySQL؛
- طبقه‌بندی دیتابیس خالی، نیمه‌کاره، نصب‌شده و foreign؛
- کاتالوگ checksumدار و history نسخه‌های SQL؛
- lock فایل و advisory lock دیتابیس؛
- recovery کنترل‌شده برای DDL ناقص؛
- فرم مرحله دوم نصاب و اجرای تأییدشده نسخه‌های ۰۰۰۱ تا ۰۰۰۵.

سخت‌سازی ۳.۲.۱ شامل Diagnostics Gate، بررسی دقیق schema، اعتبارسنجی History و recovery نسخه‌های ۰۰۰۱ تا ۰۰۰۳ است.

## فاز ۳.۳ — نصب واقعی و نخستین مالک

وضعیت: تکمیل‌شده و آماده بررسی کاربر.

- فرم مرحله سوم برای نام سایت، URL، locale، timezone و اطلاعات Owner؛
- تولید امن `.env` و APP_KEY با نوشتن اتمیک و بدون بازنویسی فایل موجود؛
- ایجاد نخستین Owner با bcrypt، نقش/مجوزهای سیستمی، Settings و Module Registry پایه؛
- کنترل مالکیت دیتابیس، جلوگیری از تصاحب نصب قبلی و ثبت رویداد امنیتی؛
- journal خصوصی برای ادامه پس از شکست و فعال‌سازی marker فقط پس از تکمیل کامل؛
- ابطال Setup Token و خاتمه نشست پس از موفقیت.

## فاز ۳.۴ — اعتبارسنجی نهایی نصاب مستقل

وضعیت: تکمیل‌شده و آماده بررسی کاربر.

- تست یکپارچه مسیر HTTP نصب در محیط MySQL ایزوله؛
- تأیید ورود واقعی Owner از `/auth/login`، نشست `/auth/me` و مجوزهای Owner؛
- آزمون recovery پس از شکست marker و failure مرحله ابطال Setup Token؛
- جلوگیری از bypass HTTPS با Host جعلی، نصب هم‌زمان و افشای فایل‌های private؛
- چک‌لیست پذیرش دستی cPanel بدون استقرار واقعی؛
- تکمیل کنترل‌های SQLite/MySQL، Syntax، Pint، Composer، Secret Scan و CI.

## فاز ۴ — آپدیتر و بازیابی

### فاز ۴.۱ — معماری Updater و مدیریت نسخه‌ها

وضعیت: تکمیل‌شده؛ قراردادها و کشف امن نسخه.

- منبع واحد نسخه‌های هسته، schema، نصاب، Updater، ماژول و قالب؛
- Semantic Versioning و جلوگیری از downgrade؛
- Release Manifest نسخه‌دار با checksum، signature metadata، مسیرهای محافظت‌شده و تغییرات دیتابیس؛
- GitHub Release Provider با allowlist، timeout، cache و رفتار آفلاین؛
- State Machine و قرارداد Audit بدون دانلود، اجرا یا جایگزینی بسته.

### فاز ۴.۲ — اجرای امن به‌روزرسانی

وضعیت: تکمیل‌شده؛ دریافت و اعتبارسنجی بسته در staging خصوصی، بدون نصب.

- Path Validator مشترک و Protected Path Policy؛
- دریافت جریانی online از GitHub و مسیر offline مشترک؛
- Ed25519، Trust Store و قرارداد چرخش کلید؛
- ZIP hardening، تطبیق کامل Manifest، SHA-256، اندازه و فضای دیسک؛
- state پایدار، operation lock، cleanup و خروجی `backup_pending`.

### فاز ۴.۳ — اعمال، Backup و Recovery

#### فاز ۴.۳.۱ — Backup و Recovery

وضعیت: پیاده‌سازی‌شده؛ snapshot و recovery کنترل‌شده آماده است، اما apply انجام نمی‌شود.

- اتصال preflight Updater به بررسی واقعی MySQL، schema و SQL History؛
- تشخیص Document Root برای `public/` و ساختار cPanel `public_html/`؛
- Backup فایل‌های ضروری و MySQL با PDO، Manifest خصوصی و SHA-256؛
- health check، lock، state پایدار و recovery کنترل‌شده پس از شکست؛
- Maintenance انحصاری فایل/MySQL، برآورد فضای واقعی و رد ساختارهای دیتابیس پشتیبانی‌نشده؛
- SQL streaming، snapshot مسیر مستقل `public_html` و ثبت `removable_files` برای rollback کنترل‌شده؛
- retry امن recovery پس از قطع عملیات و تست‌های ایزوله برای روابط، NULL، Unicode، binary، دستکاری، کمبود فضا و هم‌زمانی.

#### فاز ۴.۳.۲ — اعمال به‌روزرسانی و بازیابی عملیاتی

وضعیت: تکمیل‌شده؛ موتور مستقل Apply، Health Check و Rollback آماده توسعه پنل در مرحله بعد است.

- اعتبارسنجی مجدد package، امضا، نسخه نصب‌شده، Diagnostics و SQL History واقعی پیش از تغییر؛
- نگه‌داری یک Maintenance lease از ابتدای backup تا پایان Apply یا Rollback و مسدودسازی مسیرهای نوشتن HTTP؛
- جایگزینی اتمیک فایل‌ها، حذف کنترل‌شده فایل‌های منسوخ و نگاشت `public_html` مستقل؛
- اجرای SQL نسخه‌دار با Runner موجود و کاتالوگ ترکیبی package، بدون SSH، Composer، Artisan یا Node.js؛
- Health Check نسخه canonical، دیتابیس و History، ثبت `completed` فقط پس از موفقیت کامل؛
- Rollback خودکار فایل و MySQL، recovery پایدار پس از قطع عملیات و حفظ Maintenance در شکست بازیابی؛
- تست‌های ایزوله برای موفقیت، شکست فایل/SQL/Health، قطع عملیات، هم‌زمانی، حفاظت مسیر و حفظ APP_KEY.

#### فاز ۴.۴ — پذیرش نهایی موتور به‌روزرسانی

وضعیت: تکمیل‌شده؛ پرونده فاز چهارم بسته شد.

- جلوگیری از استفاده مستقیم از backup قدیمی و حفظ داده‌های جدید کاربران در Rollback؛
- Health Check با اجرای واقعی bootstrap Laravel؛
- پوشش Maintenance برای مسیرهای نوشتن احراز هویت و انتشار زمان‌بندی‌شده؛
- اعتبارسنجی مجدد package و SQL بلافاصله پیش از اجرای تغییر؛
- رفع هشدارهای CI و اجرای سه سناریوی پذیرش Apply موفق، Rollback و Recovery پس از قطع عملیات.

## فاز ۵ — پنل مدیریت

وضعیت: **۵.۱، ۵.۲، ۵.۳.۱، ۵.۳.۲، ۵.۳.۳، فاز ۵.۴، ۵.۵ و ۵.۶ تکمیل‌شده‌اند**.

زیرمرحله‌های این فاز در [ADMIN_PANEL.md](ADMIN_PANEL.md) ثبت شده‌اند:

1. پوسته، داشبورد، ناوبری RTL، تم و قرارداد کامپوننت‌ها؛
2. مدیریت کاربران، Agentها، نقش‌ها، مجوزها، توکن‌ها، نشست‌ها، احراز دومرحله‌ای و سوابق امنیتی؛
3. **۵.۳ — مدیریت محتوا** با زیرمراحل در [ADMIN_PANEL.md](ADMIN_PANEL.md): ۵.۳.۱ CRUD و گردش‌کار پایه محتوا؛ ۵.۳.۲ ویرایشگر Tiptap محلی؛ ۵.۳.۳ مدیریت SEO؛
4. رسانه و گالری؛
5. دیدگاه‌ها و پیام‌ها؛
6. تنظیمات، audit، سلامت و آمار؛
7. رویدادهای رابط و Adaptive Polling؛
8. پذیرش، دسترسی‌پذیری، امنیت و آماده‌سازی انتشار UI.

۵.۱ پوسته و داشبورد پایه را فراهم کرد. ۵.۲ مدیریت هویت و دسترسی را روی APIهای فاز دوم اضافه کرد. مرحله ۵.۳.۱ مدیریت مطالب، صفحات، دسته‌بندی‌ها و برچسب‌ها را تکمیل کرد. فاز ۵.۳.۲ ویرایشگر تمام‌صفحه Tiptap و ذخیره خودکار پیش‌نویس را تکمیل کرد. ۵.۳.۳ خروجی metadata، robots.txt، sitemap.xml، JSON-LD، ویرایش SEO محتوا و ریدایرکت نامک را اضافه کرد. فاز ۵.۴ در چهار مرحله انجام شد: ۵.۴.۱ زیرساخت و کتابخانه رسانه؛ ۵.۴.۲ مدیریت گالری تصاویر؛ ۵.۴.۳ اتصال انتخابگر رسانه و گالری به Tiptap؛ ۵.۴.۴ پذیرش نهایی.

## فاز ۵.۴ — رسانه و گالری

1. **۵.۴.۱ زیرساخت و کتابخانه رسانه:** بارگذاری ایمن، metadata، جستجو، صفحه‌بندی و مشتقات محلی تصویر.
2. **۵.۴.۲ مدیریت گالری تصاویر:** آلبوم‌ها، انتخاب تصاویر موجود، ترتیب، metadata، طرح نمایش، پیش‌نمایش و API.
3. **۵.۴.۳ یکپارچه‌سازی ویرایشگر:** اتصال انتخاب چند تصویر/گالری به Tiptap و فیلدهای محتوایی.
4. **۵.۴.۴ ارائه و پذیرش:** تکمیل شد؛ خروجی عمومی، تشخیص تکراری با مجوز، محاسبه سهمیه، بودجه حافظه تصویر و کنترل ارجاعات رسانه با بکاپ و Updater بررسی شدند. Schema level 9 افزوده شد.

## استقلال از منابع خارجی

تمام منابع اجرایی و رابط پنل، از جمله فونت‌ها، آیکن‌ها، CSS و JavaScript، باید محلی و داخل بسته پروژه باشند. در runtime به CDN، سرویس فونت، کتابخانه یا API شخص ثالث وابستگی ایجاد نشود؛ ارتباط صریح محصول با GitHub برای Releaseهای Updater خارج از این قاعده رابط پنل است.

## فازهای تکمیل‌شده ۵.۵ و ۵.۶

- فاز ۵.۵: دیدگاه‌های مهمان/عضو، moderation و گزارش امن، صندوق پیام، پاسخ داخلی، تخصیص، آرشیو و APIهای دارای Scope.
- فاز ۵.۶: رابط تنظیمات مرکزی، سلامت سیستم، مدیریت ماژول‌ها و آماده‌سازی رابط مدیریتی Updater بر پایه سرویس‌های مستقل موجود؛ راهنمای API ربات‌ها و سیاست صدور توکن.
- فاز ۵.۷: رویدادهای زنده و Adaptive Polling.
- فاز ۵.۸: بازطراحی ظاهری پنل.

## فاز ۶ — موتور قالب

نصب، preview، فعال‌سازی، update مستقل و RTL؛ طراحی archiveهای عمومی دسته‌بندی و برچسب و اتصال خروجی SEO آن‌ها به قالب.

## فاز ۷ — سایت امین

Site Package مستقل، قالب و محتوای سایت امین بدون وابستگی core.

## فاز ۸ — آزمایش و انتشار عمومی

آزمون هاست محدود، شکست/recovery، license/security review و release عمومی.
