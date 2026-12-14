# قرارداد پیام‌ها

قرارداد `App\Contracts\Modules\MessageManager` با `MessageManagerService` و پنل صندوق پیام پیاده‌سازی شده است. جداول `messages`، `message_replies` و `message_events` در Migration افزایشی و SQL نسخه 0010 ایجاد می‌شوند.

پیام باید شناسه مستقل، نوع منبع، اطلاعات حداقلی فرستنده، payload حفاظت‌شده، وضعیت خوانده‌شدن، مسئول، پاسخ‌ها، archive state و تاریخچه عملیات داشته باشد. اطلاعات شخصی فرستنده نباید در پاسخ عمومی، log یا Audit خام منتشر شود.

فرم عمومی `/contact` پیام را با وضعیت `unread` ثبت می‌کند. تمام عملیات `read`، `assign`، `reply` و `archive` در Service با permission و Resource Scope کنترل و در Audit و تاریخچه پیام ثبت می‌شوند. پاسخ داخلی با `delivery_status=internal` ذخیره می‌شود؛ تا زمانی که تنظیمات معتبر mail وجود نداشته باشد، هیچ ایمیلی ارسال نمی‌شود.
