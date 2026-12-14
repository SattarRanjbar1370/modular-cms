# دیدگاه‌ها و پیام‌ها

فاز ۵.۵ دو مرز مستقل اما هم‌راستا دارد:

- `CommentManager` و `CommentManagerService` برای دیدگاه‌های مهمان/عضو، پاسخ parent، moderation، گزارش، جستجو، صفحه‌بندی و زباله‌دان؛
- `MessageManager` و `MessageManagerService` برای فرم تماس، صندوق مدیریتی، تخصیص، پاسخ داخلی و تاریخچه رویدادها.

متن این دو ماژول plain text ذخیره می‌شود و HTML خام وارد پاسخ یا Audit نمی‌شود. مجوزهای `comments.*` و `messages.*` در middleware و Service بررسی می‌شوند و Resource Scope توکن روی شناسه دیدگاه/پیام اعمال می‌شود.

Migration لاراول `2026_12_14_001000_create_community_tables.php` و SQL مستقل `database/versions/0010_community.sql` همسان هستند. اجرای SQL نسخه ۰۰۱۰ افزایشی است و داده‌های قبلی را حذف نمی‌کند.

مسیرهای اصلی:

- عمومی: `POST /comments` و `POST /contact`؛
- پنل: `/admin?view=comments` و `/admin?view=messages`؛
- API: `/api/v1/comments` و `/api/v1/messages` با Bearer Token و مجوزهای مربوط.
