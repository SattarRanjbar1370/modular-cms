# قرارداد نظرات

قرارداد `App\Contracts\Modules\CommentManager` برای اتصال آینده نظرات تعریف شده و implementation آن خارج از فاز ۲.۴ است.

هر نظر باید به محتوای مجاز، نویسنده عضو یا اطلاعات حداقلی مهمان، parent اختیاری، وضعیت moderation، زمان ثبت، گزارش‌ها و شناسه audit متصل باشد. `create` و `reply` باید وضعیت فعال‌بودن نظرات محتوا، مجوز محتوا، rate limit و ضد Spam را در Service اعمال کنند.

تصمیم‌های moderation (`approve`، `reject`، `pending` و `spam`) فقط توسط Human/Agent دارای مجوز انجام می‌شوند و زنجیره parent نباید امکان دسترسی به محتوای غیرمجاز را ایجاد کند.
