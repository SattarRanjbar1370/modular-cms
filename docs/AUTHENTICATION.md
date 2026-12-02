# احراز هویت

## انسان

Guard استاندارد web از Laravel session استفاده می‌کند. مسیرهای اصلی:

| مسیر | هدف |
| --- | --- |
| POST /auth/login | ورود password و آغاز چالش TOTP |
| POST /auth/2fa/verify | تکمیل ورود با TOTP یا recovery code |
| POST /auth/logout | خروج کامل و بازتولید CSRF token |
| GET /auth/me | مشاهده هویت فعلی |
| POST /auth/confirm-password | ثبت احراز مجدد پانزده‌دقیقه‌ای |
| POST /auth/password/change | تغییر password پس از احراز مجدد |
| POST /auth/password/forgot | Laravel Password Broker |
| POST /auth/password/reset | تکمیل reset با broker |

ورود با 5 تلاش در دقیقه برای ترکیب email/IP محدود می‌شود. ورود موفق شمارنده خطا را صفر می‌کند و last_login را ثبت می‌کند. پاسخ ورود ناموفق اطلاعاتی درباره وجود حساب افشا نمی‌کند.

## TOTP

secret با encrypted cast لاراول و recovery codeها به‌صورت hash ذخیره می‌شوند. مقدار خام recovery code فقط هنگام فعال‌سازی برگردانده می‌شود و هر code یک‌بار مصرف است. secret و recovery code هرگز در event metadata ذخیره نمی‌شوند.

چالش login دومرحله‌ای پنج دقیقه اعتبار دارد، حداکثر پنج تلاش می‌پذیرد و پس از رسیدن به سقف برای مدت کوتاه قفل می‌شود. فراخوانی مجدد login با password معتبر، چالش فعال و شمارنده آن را reset نمی‌کند. غیرفعال‌سازی TOTP به `recent.auth` و یک TOTP یا Recovery Code معتبر نیاز دارد.

## نشست‌ها

جدول sessions و Laravel database session driver برای مشاهده و لغو نشست‌های فعال آماده است. تعلیق کاربر، نشست‌های database او را حذف و tokenهایش را revoke می‌کند.

Middleware `active.user` در هر درخواست web پس از احراز نشست، status، تعلیق و تاریخ انقضای دسترسی را دوباره بررسی می‌کند و نشست قدیمی حساب غیرفعال را invalidate می‌کند.

## Agent و API Token

توکن خام با پیشوند mc_ فقط در پاسخ ایجاد یا چرخش برگردانده می‌شود. فقط SHA-256 آن ذخیره می‌شود؛ revoke و expiry در هر request بررسی می‌شود. API بدون session و password Agent کار می‌کند.

## فرضیات محیط

فعال بودن pdo_mysql، APP_KEY معتبر و مسیر امن تنظیمات توسط Installer/Diagnostics مستقل بررسی می‌شود. session تولیدی فعلاً به‌صورت file تنظیم می‌شود تا نصب اولیه به جدول اضافی وابسته نباشد؛ محدودیت‌های هاست اشتراکی همچنان باید در محیط واقعی جداگانه تأیید شوند.
