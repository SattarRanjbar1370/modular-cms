# تکمیل و پذیرش نصب مستقل Modular CMS — فازهای ۳.۳ و ۳.۴

## ترتیب عملیات

1. اپراتور با Setup Token، نشست امن و CSRF معتبر وارد می‌شود.
2. Diagnostics در همان محیط اجرا و نتیجه critical آن دوباره پیش از عملیات حساس بررسی می‌شود.
3. اتصال PDO، preflight عمیق و تاریخچه SQL نسخه‌های ۰۰۰۱ تا ۰۰۰۵ تأیید می‌شوند.
4. وجود marker، Owner یا User قبلی بررسی می‌شود. دیتابیس دارای مالک یا وضعیت مبهم هرگز تصاحب نمی‌شود.
5. فرم مرحله سوم نام سایت، URL، locale، timezone، نام و ایمیل مالک و رمز مالک را دریافت می‌کند.
6. `.env` فقط در صورت نبود فایل، خارج از Document Root و با APP_KEY تصادفی تولید می‌شود.
7. نقش‌ها، مجوزها، کاربر Owner، `site_owners`، تنظیمات عمومی، ماژول‌های پایه و رویداد امنیتی در یک transaction ایجاد می‌شوند.
8. پس از تأیید نهایی فایل محیط و Owner، marker به‌صورت اتمیک فعال می‌شود.
9. hash Setup Token حذف، نشست نصاب خاتمه و صفحه موفقیت نمایش داده می‌شود.

در پذیرش نهایی، ورود Owner از مسیر واقعی `/auth/login` و نشست `/auth/me` بررسی می‌شود؛ صرفاً تطبیق hash رمز برای اعلام موفقیت کافی نیست. Owner باید مجوزهای پایه خود را نیز از طریق `AuthorizationService` داشته باشد.

## Recovery

`storage/installer/installation.pending.json` فقط برای ادامه flow استفاده می‌شود و شامل رمز دیتابیس، رمز مالک، Setup Token یا APP_KEY خام نیست. اگر failure بعد از ایجاد `.env` یا Owner رخ دهد، اجرای بعدی hash فایل، fingerprint ورودی، Owner و رویداد `installation.provisioned` را تطبیق می‌دهد. رمز Owner هرگز در recovery تغییر نمی‌کند.

وجود Owner بدون evidence معتبر، وجود User قبلی، تغییر `.env` یا تغییر ورودی‌های نصب باعث توقف کنترل‌شده می‌شود. marker فقط در انتهای موفق flow معتبر است.

اگر marker فعال شده باشد، هر failure در حذف Setup Token یا پاک‌سازی journal نباید marker را حذف کند و retry باید با `CMS_ALREADY_INSTALLED` متوقف شود. این رفتار عمداً نصب تکمیل‌شده را قفل نگه می‌دارد تا recovery دستی و کنترل‌شده انجام شود.

## تنظیمات تولیدشده

فایل `.env` شامل `APP_ENV=production`، `APP_DEBUG=false`، `APP_KEY=base64:<32-byte-key>`، `APP_URL`، `APP_TIMEZONE` و تنظیمات MySQL است. مقادیر با quoting امن نوشته می‌شوند تا رمز دیتابیس دارای نویسه‌های خاص بدون Env Injection پردازش شود.

فایل `.env`، APP_KEY و رمز دیتابیس نباید وارد Git، session، state، journal یا log شوند. برای ورود بعدی مالک از API احراز هویت موجود در `/auth/login` استفاده می‌شود.

## پذیرش هاست اشتراکی

چیدمان cPanel، مجوزهای فایل، HTTPS، حفاظت فایل‌های private و مراحل بررسی دستی در `docs/INSTALLER_MANUAL_ACCEPTANCE.md` ثبت شده است. این فاز تست روی هاست واقعی یا استقرار را انجام نمی‌دهد.
