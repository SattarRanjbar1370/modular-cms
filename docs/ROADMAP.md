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

## فاز ۲.۲ — هسته CMS

پس از تأیید کاربر: content models، pages/posts/categories، revisions، settings و service contracts.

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
