# قرارداد نظرات

قرارداد `App\Contracts\Modules\CommentManager` اکنون با `CommentManagerService` پیاده‌سازی شده است. جداول `comments` و `comment_reports` در Migration افزایشی و SQL نسخه 0010 ایجاد می‌شوند.

هر نظر باید به محتوای مجاز، نویسنده عضو یا اطلاعات حداقلی مهمان، parent اختیاری، وضعیت moderation، زمان ثبت، گزارش‌ها و شناسه audit متصل باشد. `create` و `reply` باید وضعیت فعال‌بودن نظرات محتوا، مجوز محتوا، rate limit و ضد Spam را در Service اعمال کنند.

دیدگاه مهمان و عضو ابتدا `pending` است و متن آن به plain text تبدیل می‌شود تا HTML و XSS ذخیره نشود. تصمیم‌های moderation (`approved`، `rejected`، `pending` و `spam`) فقط توسط Human/Agent دارای `comments.approve` انجام می‌شوند. فهرست پنل و API، Resource Scope توکن را روی خود دیدگاه اعمال می‌کنند و پاسخ سلسله‌مراتبی parent را حفظ می‌کند. حذف مدیریتی soft-delete است و بازیابی از مسیر مجاز انجام می‌شود.
