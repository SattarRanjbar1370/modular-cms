# نیازمندی‌های Installer و Updater آینده

این سند قرارداد کلی Installer/Updater و وضعیت اجرای آن‌ها را نگه می‌دارد. در فاز ۳.۱ فقط bootstrap مستقل و Diagnostics محیط پیاده‌سازی شده است؛ اتصال دیتابیس، اجرای SQL، owner، updater و recovery هنوز ساخته نشده‌اند.

## وضعیت فاز ۳.۱

- bootstrap مستقل بدون Laravel، vendor، Composer، Node.js یا Artisan؛
- entry point عمومی محدود در `public/installer/index.php`؛
- Setup Token هش‌شده، نشست محدود، CSRF، rate limit و lock اتمیک؛
- state و session خارج از public با ذخیره‌سازی اتمیک؛
- بررسی نسخه PHP، extensionها، رمزنگاری، filesystem، document root، public exposure، limits و shared-host compatibility؛
- اجرای Diagnostics در مرورگر و ثبت خلاصه نتیجه؛
- اتصال دیتابیس به‌صورت عمدی `skipped` است و هیچ SQL یا Migration از مسیر نصاب اجرا نمی‌شود.

## محیط پایه

- PHP `^8.3`؛
- افزونه‌های `mbstring`، `pdo_mysql`، `dom` و `libxml`؛ افزونه‌های استاندارد Laravel مانند `ctype`، `fileinfo`، `json`، `openssl`، `tokenizer` و XML نیز باید بررسی شوند؛
- MySQL 8.0+ یا MariaDB سازگار با SQL قرارداد؛ CI فعلی با MySQL 8.4 آزمایش می‌کند؛
- Composer، Node.js، SSH و Artisan نباید پیش‌نیاز اجرای نصاب/آپدیتر روی هاست اشتراکی باشند.

## Schema و ارتقا

نصاب آینده باید SQLهای 0001 تا 0005 را با checksum و تاریخچه اجرای مستقل و یک‌بار برای هر نسخه اجرا کند. `0004` و `0005` از `ALTER TABLE ... ADD COLUMN` استاندارد استفاده می‌کنند، چون MySQL 8.4 شکل `ADD COLUMN IF NOT EXISTS` مورد استفاده قبلی را نمی‌پذیرد؛ runner باید در مسیر ارتقا وجود ستون را preflight کند و نسخه ثبت‌شده را دوباره اجرا نکند. SQL نسخه 0001 و نسخه‌های قبلی بدون بررسی تغییر نمی‌کنند؛ افزوده‌های رجیستری ماژول در `0005_module_registry_contract.sql` آمده‌اند. Migrationهای Laravel و SQL باید روی MySQL خالی و دیتابیس دارای داده موجود مقایسه شوند و داده‌های Revision، محتوا، Settings، رسانه و قالب حذف نشوند.

## مرز فایل و secret

هسته و vendor ترجیحاً خارج از `public_html` هستند. فقط entry point و فایل‌های عمومی در document root قرار می‌گیرند. `app`، `config`، `database`، `vendor`، backup، media خصوصی و `.env` نباید مستقیم قابل دریافت باشند. APP_KEY فقط در environment/config امن نگه‌داری می‌شود و Installer آن را ایجاد یا حفظ می‌کند؛ مقدار قبلی هنگام update بازنویسی نمی‌شود.

## داده اولیه و دسترسی

Installer آینده باید نخستین owner را در جریان تعاملی و امن ایجاد کند؛ هیچ حساب، password یا token پیش‌فرض مجاز نیست. مسیرهای نوشتنی باید فقط `cms-data`، storage runtime و logهای کنترل‌شده باشند. Cron برای اجرای scheduler محتوا اختیاری و قابل مستندسازی است؛ هسته نباید به Cron برای boot شدن وابسته باشد.

## cPanel بدون SSH

قبل از اعلام موفقیت نصب باید PHP version، extensionها، دسترسی نوشتن، DB connection، document root، مسدودبودن فایل‌های حساس، فضای دیسک و قابلیت اجرای SQL بررسی شوند. اگر جداسازی public/private یا امضای بسته قابل تضمین نباشد، نصب یا update باید متوقف شود.
