# نقشه راه

## فاز ۱ — تحلیل، معماری و زیرساخت اولیه

وضعیت: آماده بررسی کاربر

- ممیزی پروژه مرجع؛
- اسکلت تمیز Laravel؛
- قرارداد معماری، دیتابیس، installer، updater و theme؛
- Git، مجوز، gitignore و CI اولیه.

## فاز ۲ — هسته CMS

- مدل‌های core؛
- guard، roles و permissions؛
- settings، audit log و service contracts؛
- posts/pages/categories/revisions.

## فاز ۳ — نصاب مستقل

- diagnostics محیط؛
- اتصال MySQL؛
- اجرای schema نسخه‌دار؛
- ساخت administrator و قفل پایان نصب.

## فاز ۴ — آپدیتر و بازیابی

- manifest/signature/checksum؛
- release staging؛
- backup، lock، migration runner و rollback؛
- API فرمان به‌روزرسانی.

## فاز ۵ — پنل مدیریت

- مدیریت محتوا، کاربران، نظرات، پیام‌ها، رسانه و آمار؛
- audit و permission matrix؛
- تست امنیتی و responsive admin.

## فاز ۶ — موتور قالب

- نصب، فعال‌سازی، preview و update قالب؛
- تنظیمات theme، RTL و قرارداد view؛
- تست حفظ محتوا هنگام تعویض قالب.

## فاز ۷ — سایت امین

- ساخت Site Package مستقل؛
- انتقال کنترل‌شده محتوای لازم؛
- تنظیم قالب و رسانه بدون واردکردن وابستگی سایت به core.

## فاز ۸ — آزمایش و انتشار عمومی

- تست نصب روی هاست‌های محدود؛
- تست شکست و recovery؛
- dependency/license/security review؛
- release عمومی، راهنمای نصب و سیاست پشتیبانی.
