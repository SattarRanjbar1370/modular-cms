# امنیت نصاب مستقل

## Setup Token

- token خام در فایل، دیتابیس، URL، query string، log یا repository ذخیره نمی‌شود؛
- فقط hash مقاوم به brute-force در `storage/installer/setup-token.hash` نگه‌داری می‌شود؛
- ابزار تولید token در `installer/bin` قرار دارد و نباید از مسیر وب اجرا شود؛
- پس از انتقال hash به هاست، مقدار خام باید از یادداشت‌ها و خروجی‌های قابل دسترسی حذف شود؛
- فایل hash باید خارج از `public_html` و با دسترسی محدود نگه‌داری شود؛
- token پیش‌فرض یا حساب پیش‌فرض وجود ندارد.

## نشست و عملیات

- cookie نشست `HttpOnly`، `SameSite=Strict` و در HTTPS دارای `Secure` است؛
- نشست پس از ورود regenerate می‌شود و عمر محدودی دارد؛
- login و logout فقط با درخواست POST و CSRF معتبر انجام می‌شوند؛ درخواست logout نامعتبر نشست را تغییر نمی‌دهد؛
- login به rate limit وابسته است و تلاش‌های ناموفق در مسیر private ثبت می‌شوند؛
- اجرای Diagnostics با lock فایل و `flock` از اجرای هم‌زمان جلوگیری می‌کند؛
- lock، state، attempt counter و session در مسیر خارج از public و با نوشتن اتمیک ذخیره می‌شوند؛
- جزئیات Diagnostics فقط پس از احراز Setup Token در همان نشست نمایش داده می‌شود؛
- پاسخ‌ها CSP، `nosniff`، `X-Frame-Options`، `Referrer-Policy` و cache-control محافظتی دارند؛
- همه متن‌های نمایش‌داده‌شده از مسیر escape عبور می‌کنند.

## مرز عمومی و مسیرها

فقط `public/installer/index.php` و assetهای عمومی مجازند در document root باشند. `app`، `bootstrap`، `config`، `database`، `vendor`، `.env`، `storage` و سورس داخلی نصاب نباید از وب قابل دریافت باشند. Path Guard مسیرهای state را داخل storage معتبر نگه می‌دارد و symlink را برای این مسیرها رد می‌کند.

## نشانگر نصب نهایی

نصاب برای تشخیص نصب واقعی به `storage/installer/installed.marker` مستقل از `state.json` تکیه می‌کند. اگر `state.json` به‌تنهایی مقدار `installed` داشته باشد، نصاب آزمایشی قفل نمی‌شود. marker باید خارج از public، غیرقابل‌جایگزینی با symlink و دارای محتوای معتبر باشد؛ marker نامعتبر باعث توقف کنترل‌شده عملیات می‌شود. فعال‌سازی marker در مسیر واقعی نصب به فاز ۳.۳ موکول شده و فاز ۳.۱.۱ آن را روی پروژه فعال نمی‌کند.

فقط پس از فعال بودن marker، ورود با Setup Token قدیمی و اجرای Diagnostics یا عملیات نصاب مسدود می‌شود. خروج امن همچنان فقط با POST و CSRF معتبر اجازه دارد تا نشست باقی‌مانده قابل بستن باشد.

## محدودیت فاز

فاز ۳.۲ فقط اتصال موقت PDO، preflight و SQL نسخه‌دار را اضافه می‌کند. رمز دیتابیس در هیچ runtime state یا log ذخیره نمی‌شود و خطاهای PDO به پیام کنترل‌شده تبدیل می‌شوند. این فاز owner نمی‌سازد، `APP_KEY` را تغییر نمی‌دهد و marker نصب واقعی را فعال نمی‌کند.

## حفاظت اتصال و SQL

- DSN از ورودی‌های allowlist ساخته می‌شود و امکان تزریق option یا مسیر فایل ندارد؛
- `PDO::ATTR_EMULATE_PREPARES` خاموش، charset ثابت و timeout محدود است؛
- دیتابیس foreign یا دارای schema ناشناخته هرگز تصاحب نمی‌شود؛
- SQL فقط از کاتالوگ local نسخه‌دار با checksum خوانده می‌شود؛
- قفل فایل و `GET_LOCK` MySQL از اجرای هم‌زمان جلوگیری می‌کنند؛
- نسخه‌های اجراشده با checksum و postcondition تطبیق داده می‌شوند؛
- شکست DDL با `recovery_required` ثبت می‌شود و rollback غیرواقعی وعده داده نمی‌شود؛
- تست‌های MySQL به دیتابیس‌های اختصاصی محدود هستند و به `modular_cms_local` متصل نمی‌شوند.
- مسیرهای اتصال و SQL به Diagnostics موفق و معتبر وابسته‌اند؛ نتیجه قابل‌ویرایش session یا فرم مرورگر پذیرفته نمی‌شود؛
- شکست critical در Diagnostics بعد از موفقیت قبلی نیز عملیات را متوقف و state را به `diagnostics_failed` تبدیل می‌کند؛
- تاریخچه نسخه‌ها از نظر status، checksum، نسخه ناشناس، ترتیب و زمان‌های terminal پیش از شروع نسخه جدید اعتبارسنجی می‌شود؛
- جدول هم‌نام با ستون، type، index یا foreign key مغایر هرگز با `IF NOT EXISTS` پذیرفته نمی‌شود.

## استقرار امن

قبل از استفاده روی هاست واقعی، HTTPS، document root، مجوز فایل‌ها، backup و سیاست دسترسی File Manager باید جداگانه بررسی شوند. اگر جداسازی public/private یا حفاظت فایل‌های حساس قابل تضمین نباشد، Diagnostics باید شکست بخورد و نصب ادامه پیدا نکند.
