# معماری دیتابیس

## اصول

- schema اصلی با SQLهای شماره‌گذاری‌شده در database/versions تعریف می‌شود؛
- هر نسخه یک شناسه یکتا، checksum، زمان اجرا و نتیجه ثبت می‌کند؛
- migration روی نصب واقعی نباید به Artisan یا Composer وابسته باشد؛
- content و media به theme وابسته نمی‌شوند؛
- database/versions/0001_identity_and_access.sql باید با migrationهای فاز ۲.۱ هم‌تراز بماند.

## جداول هویت فاز ۲.۱

users، agents، roles، permissions، role_user، role_agent، role_permissions، user_permissions، agent_permissions، api_tokens، access_scopes، site_owners، two_factor_authentications، sessions، password_reset_tokens، security_events و audit_logs.

site_owners.id = 1 singleton است و user_id unique دارد. tokenها polymorphic هستند و token_hash unique است. جدول‌های grant پنجره زمانی و effect دارند.

## تطابق

IdentitySchema::tables() قرارداد ستون‌های identity را نگه می‌دارد. تست parity وجود هر جدول و ستون را پس از اجرای migration بررسی می‌کند و متن SQL نسخه‌دار را برای همان ستون‌ها کنترل می‌کند. SQL نسخه‌دار MySQL 8+/MariaDB-compatible است؛ تست CI با MySQL واقعی نیز اجرا می‌شود.

## داده اولیه

IdentitySeeder فقط permission و roleهای system را ایجاد می‌کند. هیچ User، owner، password یا token ایجاد نمی‌شود؛ Installer آینده باید نخستین owner را با جریان امن بسازد.

## جداول هسته فاز ۲.۲

فاز ۲.۲ سه جدول مستقل اضافه می‌کند:

- `settings`: namespace، نوع، مقدار رمزگذاری‌شده یا عادی، مقدار پیش‌فرض، validation rules و visibility؛
- `setting_changes`: تاریخچه hashشده تغییرات بدون مقدار خام؛
- `modules`: رجیستری حداقلی ماژول‌ها، نسخه و وضعیت فعال‌سازی.

کلید کامل Settings با قالب `namespace.name` در ستون `key` نگه‌داری می‌شود و ستون `namespace` باید با بخش اول کلید یکسان باشد. این قرارداد، همراه با unique ترکیبی namespace/key، از برخورد کلیدهای ماژول‌ها و هسته جلوگیری می‌کند.

Migration `2026_12_01_000300_create_core_settings_and_modules_tables.php` این جداول را فقط در صورت نبودن می‌سازد و هنگام اجرای مجدد داده‌ها را حذف نمی‌کند. قرارداد SQL مستقل آن در `database/versions/0002_core_settings_and_modules.sql` است؛ فایل SQL نسخه 0001 تغییر نکرده است.

## جداول محتوای فاز ۲.۳

`categories`، `tags`، `posts`، `pages`، `category_post`، `post_tag`، `content_revisions` و `idempotency_keys` در migration `2026_12_02_000400_create_content_tables.php` ایجاد می‌شوند. قرارداد مستقل MySQL در `database/versions/0003_content_management.sql` قرار دارد.

محتوا soft delete می‌شود، taxonomy به‌صورت رابطه‌ای نگه‌داری می‌شود و revisionها با polymorphic key به Post یا Page متصل هستند. `published_snapshot` نسخه public را از draft جاری جدا می‌کند و `lock_version` برای optimistic locking است. اجرای دوباره migration داده‌های موجود را حذف نمی‌کند.

Migration `2026_12_02_000500_add_revision_counters_to_content_tables.php` ستون `revision_version` را به Posts و Pages اضافه می‌کند. SQL مستقل آن در `database/versions/0004_content_hardening.sql` است و برای نصب پس از نسخه 0003 اجرا می‌شود.

Migration `2026_12_02_000600_complete_module_registry.php` ستون‌های manifest و health رجیستری ماژول را برای نصب‌های قبلی به‌صورت افزایشی اضافه می‌کند. قرارداد SQL مستقل آن `database/versions/0005_module_registry_contract.sql` است؛ این نسخه فقط metadata اعلانی اضافه می‌کند و داده ماژول‌ها را حذف نمی‌کند. SQLهای `0004` و `0005` برای MySQL 8.4 با `ADD COLUMN` استاندارد نوشته شده‌اند؛ SQL runner آینده باید تاریخچه نسخه را ثبت کند و در ارتقا، وجود ستون را پیش از اجرای نسخه preflight کند.

Migration `2026_12_06_000700_add_seo_fields_and_slug_redirects.php` metadata SEO را به محتوا، دسته‌بندی و برچسب اضافه می‌کند و جدول `content_slug_redirects` را برای نامک‌های منتشرشده می‌سازد. SQL مستقل نصب آن `database/versions/0006_seo_and_slug_redirects.sql` است؛ فیلدهای قبلی مطالب و صفحات دوباره ایجاد نمی‌شوند و فایل‌های 0001 تا 0005 تغییر نکرده‌اند. نسخه schema در `config/version.php` به `0.6.0` و سطح SQL به 6 افزایش یافته است.

Media، theme، update و backup در فازهای مربوط تکمیل خواهند شد. قراردادهای آن‌ها در فاز ۲.۴ تعریف شده‌اند، اما جدول یا storage اجرایی ساخته نشده است.

## اجرای مستقل نصاب در فاز ۳.۲

نصاب مستقل با PDO به MySQL متصل می‌شود و پیش از هر تغییر، وضعیت دیتابیس، مجوزها، charset، collation و جدول‌های نامرتبط را بررسی می‌کند. تاریخچه اجرای SQL در `cms_schema_versions` با checksum و وضعیت recovery ثبت می‌شود. اجرای هم‌زمان با lock فایل و advisory lock دیتابیس کنترل می‌شود. این مسیر به `modular_cms_local` یا migrationهای Laravel متصل نمی‌شود و marker نصب واقعی را فعال نمی‌کند.

## فاز ۵.۴.۱ — کتابخانه رسانه

Migration `2026_12_06_000800_create_media_library_tables.php` و SQL مستقل `database/versions/0007_media_library.sql` جداول `media_assets` و `media_usages` را به‌صورت افزایشی ایجاد می‌کنند. SQLهای 0001 تا 0006 تغییر نکرده‌اند. `media_assets` metadata و مسیرهای فایل خصوصی را نگه می‌دارد؛ `media_usages` برای اتصال polymorphic رسانه به محتوا و گالری آماده است. نسخه schema به `0.7.0` و سطح SQL به 7 رسیده است.
## فاز ۵.۴.۲ — گالری

SQL `0008_galleries.sql` و Migration `2026_12_07_000900_create_galleries.php` جداول `galleries`، `gallery_items` و `gallery_usages` را افزایشی ایجاد می‌کنند. تصاویر فقط با UUID رسانه ارجاع می‌شوند و فایل کپی نمی‌شود. محدودیت‌های Unique و Foreign Key در Migration، SQL Runner و SchemaContract سطح ۸ برابرند. نسخه schema برابر `0.8.0` و سطح SQL برابر ۸ است.

SQL `0009_media_checksum_index.sql` و Migration `2026_12_14_000900_add_media_checksum_index.php` یک Index مستقل روی `media_assets.checksum` اضافه می‌کنند تا تشخیص فایل تکراری در کل کتابخانه بدون پیمایش کند index مالک انجام شود. این تغییر افزایشی است و داده یا محدودیت یکتای مالک را حذف نمی‌کند. نسخه schema برابر `0.9.0` و سطح SQL برابر ۹ است.

SQL `0010_community.sql` و Migration `2026_12_14_001000_create_community_tables.php` جداول دیدگاه‌ها، گزارش دیدگاه، پیام‌ها، پاسخ‌های داخلی و تاریخچه پیام را افزایشی ایجاد می‌کنند. نسخه schema برابر `1.0.0` و سطح SQL برابر ۱۰ است.
