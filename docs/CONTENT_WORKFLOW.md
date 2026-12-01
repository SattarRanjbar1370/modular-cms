# چرخه انتشار محتوا

## نسخه‌نویسی و انتشار

هر ایجاد، ویرایش و تغییر وضعیت یک `content_revision` ایجاد می‌کند. نسخه منتشرشده در `published_snapshot` نگه‌داری می‌شود. وقتی محتوای منتشرشده ویرایش می‌شود، وضعیت آن به `pending_review` برمی‌گردد و snapshot قبلی برای مسیر عمومی باقی می‌ماند.

انتشار زمان‌بندی‌شده با فرمان زیر انجام می‌شود:

```bash
php artisan content:publish-scheduled --limit=100
```

در اجرای دائمی Laravel Scheduler باید `schedule:run` هر دقیقه توسط Cron هاست فراخوانی شود. این فاز اجرای Cron یا پنل زمان‌بندی هاست را ایجاد نمی‌کند.

## ماتریس انتقال

| وضعیت فعلی | وضعیت‌های مجاز |
| --- | --- |
| `draft` | `pending_review`, `scheduled`, `published` |
| `pending_review` | `draft`, `approved`, `scheduled`, `published` |
| `approved` | `draft`, `scheduled`, `published` |
| `scheduled` | `draft`, `published` |
| `published` | `archived` |
| `archived` | `draft` |

مجوز مقصد علاوه بر ماتریس لازم است. بنابراین Agent Publisher می‌تواند از `draft` مستقیماً `published` کند، اما داشتن `approve` به‌تنهایی انتقال غیرمجاز از `draft` را ممکن نمی‌کند.

## کنترل هم‌زمانی

تمام تغییرات محتوایی `lock_version` دارند. کلاینت باید نسخه‌ای را که در آخرین پاسخ گرفته، هنگام update، transition یا restore revision ارسال کند. اختلاف نسخه با پاسخ HTTP `409` برگردانده می‌شود. شمارنده `revision_version` روی رکورد محتوا، زیر قفل ردیف، شماره revision را monotonic تولید می‌کند و unique constraint جدول revision نیز مانع تکرار نسخه است.

## Snapshot عمومی

مسیر عمومی فقط `published_snapshot.slug` را بررسی می‌کند، نه slug جاری draft. بنابراین تغییر slug در draft جدید، URL جدید را پیش از انتشار باز نمی‌کند و URL قبلی تا انتشار نسخه جدید معتبر می‌ماند. پس از انتشار slug جدید، URL قبلی طبق سیاست این فاز `404` می‌شود و redirect خودکار ایجاد نمی‌شود. canonical از snapshot خوانده می‌شود و در نبود مقدار، URL فعلی صفحه استفاده می‌شود.
