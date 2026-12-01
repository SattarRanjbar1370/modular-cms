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

پس از تأیید کاربر: مدل‌های مطالب، صفحات، دسته‌بندی‌ها، وضعیت انتشار، نسخه‌های محتوا و revisionها. این مرحله شامل Settings Service، قالب یا Installer نیست.

## فاز ۳ — نصاب مستقل

diagnostics محیط، اتصال MySQL، schema runner و ساخت نخستین owner.

## فاز ۴ — آپدیتر و بازیابی

manifest/signature/checksum، lock، backup، migration runner و rollback.

## فاز ۵ — پنل مدیریت

مدیریت محتوا، کاربران، نظرات، پیام‌ها، رسانه و آمار با UI.

## فاز ۶ — موتور قالب

نصب، preview، فعال‌سازی، update مستقل و RTL.

## فاز ۷ — سایت امین

Site Package مستقل، قالب و محتوای سایت امین بدون وابستگی core.

## فاز ۸ — آزمایش و انتشار عمومی

آزمون هاست محدود، شکست/recovery، license/security review و release عمومی.
