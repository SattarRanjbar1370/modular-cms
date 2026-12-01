# الزامات امنیتی

## هویت و دسترسی فاز ۲.۱

- password فقط با Laravel Hash و minimum length مسیرهای مدیریتی ذخیره می‌شود؛
- session guard استاندارد، session regeneration و CSRF مسیرهای web را محافظت می‌کند؛
- TOTP secret encrypted و recovery code hash‌شده است؛
- token خام، password و secret وارد audit/security metadata نمی‌شوند؛
- API token فقط با hash جست‌وجو می‌شود و revoke/expiry/status در هر request بررسی می‌شود؛
- login/API/operation rate limit فعال است؛
- status، expiry، owner-only و deny precedence در سمت سرور اعمال می‌شوند؛
- تغییر role و permission audit می‌شود و تاریخچه امنیتی توسط actor عادی قابل تغییر نیست؛
- هر request شناسه UUID و هر event actor، IP و user agent قابل ثبت دارد؛
- تعلیق user/agent دسترسی عملیاتی و tokenهای آن را قطع می‌کند.

## مالک

فقط یک User فعال می‌تواند owner باشد. حذف/تعلیق owner و ایجاد owner دوم رد می‌شود. انتقال نیازمند owner فعلی و احراز مجدد است و در transaction ثبت می‌شود.

## انتشار

پیش از release باید secret scan، Composer audit، license review و بررسی manifest/signature انجام شود. پروژه مرجع، .env، backup، dump و کلیدها وارد repository جدید نمی‌شوند.

## محدودیت فاز

Password reset از broker Laravel استفاده می‌کند، اما notification و تجربه کامل پنل در فاز پنل تکمیل می‌شود. Installer، updater، backup/recovery عملیاتی و کنترل resource در ماژول‌های محتوا هنوز پیاده‌سازی نشده‌اند.
