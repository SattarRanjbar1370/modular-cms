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
- در production ارسال اطلاعات دیتابیس و تکمیل نصب فقط روی HTTPS مجاز است؛ استثنای HTTP فقط برای اتصال loopback واقعی با `REMOTE_ADDR` و Host محلی اعمال می‌شود و جعل Host از یک client remote پذیرفته نیست؛
- login به rate limit وابسته است و تلاش‌های ناموفق در مسیر private ثبت می‌شوند؛
- اجرای Diagnostics با lock فایل و `flock` از اجرای هم‌زمان جلوگیری می‌کند؛
- lock، state، attempt counter و session در مسیر خارج از public و با نوشتن اتمیک ذخیره می‌شوند؛
- جزئیات Diagnostics فقط پس از احراز Setup Token در همان نشست نمایش داده می‌شود؛
- پاسخ‌ها CSP، `nosniff`، `X-Frame-Options`، `Referrer-Policy` و cache-control محافظتی دارند؛
- همه متن‌های نمایش‌داده‌شده از مسیر escape عبور می‌کنند.

## مرز عمومی و مسیرها

فقط `public/installer/index.php` و assetهای عمومی مجازند در document root باشند. `app`، `bootstrap`، `config`، `database`، `vendor`، `.env`، `storage` و سورس داخلی نصاب نباید از وب قابل دریافت باشند. Path Guard مسیرهای state را داخل storage معتبر نگه می‌دارد و symlink را برای این مسیرها رد می‌کند.

## نشانگر نصب نهایی

نصاب برای تشخیص نصب واقعی به `storage/installer/installed.marker` مستقل از `state.json` تکیه می‌کند. اگر `state.json` به‌تنهایی مقدار `installed` داشته باشد، نصاب آزمایشی قفل نمی‌شود. marker باید خارج از public، غیرقابل‌جایگزینی با symlink و دارای محتوای معتبر باشد؛ marker نامعتبر باعث توقف کنترل‌شده عملیات می‌شود. در فازهای پیش از ۳.۳ marker فعال نمی‌شود؛ فاز ۳.۳ آن را فقط پس از تکمیل کامل flow ایجاد می‌کند.

پس از فعال بودن marker، Setup Token قدیمی با حذف hash آن باطل و ورود یا اجرای عملیات نصاب مسدود می‌شود. خروج امن همچنان فقط با POST و CSRF معتبر اجازه دارد تا نشست باقی‌مانده قابل بستن باشد.

## تکمیل نصب و اطلاعات حساس

- فایل `.env` فقط در مسیر private پروژه و فقط وقتی ایجاد می‌شود که فایل موجود نباشد؛ بازنویسی تنظیمات نصب قبلی مجاز نیست؛
- APP_KEY با ۳۲ بایت تصادفی امن و قالب `base64:` سازگار با Laravel تولید می‌شود؛ `APP_DEBUG=false` و `APP_ENV=production` تنظیم می‌شوند؛
- رمز دیتابیس فقط در `.env` نهایی ذخیره می‌شود و در session، state، journal، URL یا log قرار نمی‌گیرد؛
- رمز مالک با bcrypt ذخیره می‌شود و در journal یا رویداد امنیتی ثبت نمی‌شود؛
- ایجاد Owner، نقش Owner، مجوزهای سیستم، Settings و ماژول‌های پایه در یک transaction انجام می‌شود؛
- وجود User یا Owner قبلی بدون evidence قابل اعتبارسنجی، به‌عنوان ابهام مالکیت رد می‌شود؛
- شکست marker یا نوشتن فایل محیط نباید Owner تکراری ایجاد کند و recovery با تطبیق hash و fingerprint انجام می‌شود.
- اگر marker فعال شود اما ابطال Setup Token یا پاک‌سازی journal شکست بخورد، نصب همچنان قفل باقی می‌ماند و اجرای مجدد به‌عنوان نصب تکمیل‌شده رد می‌شود؛ وضعیت باقی‌مانده باید فقط با recovery کنترل‌شده بررسی شود.

## محدودیت فاز

فاز ۳.۲ فقط اتصال موقت PDO، preflight و SQL نسخه‌دار را اضافه می‌کند. در فاز ۳.۳ رمز دیتابیس در هیچ runtime state یا log ذخیره نمی‌شود و خطاهای PDO به پیام کنترل‌شده تبدیل می‌شوند؛ APP_KEY و Owner فقط در flow تکمیل نصب ایجاد می‌شوند.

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
