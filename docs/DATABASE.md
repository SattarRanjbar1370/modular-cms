# معماری دیتابیس

## اصول

- schema اصلی با SQLهای شماره‌گذاری‌شده در `database/versions/` تعریف می‌شود؛
- هر نسخه یک شناسه یکتا، checksum، زمان اجرا و نتیجه ثبت می‌کند؛
- اجرای مجدد نسخه باید idempotent یا به‌صورت امن رد شود؛
- migration روی نصب واقعی نباید به Artisan یا Composer وابسته باشد؛
- حذف داده در update مجاز نیست مگر migration صریح، backup معتبر و مسیر recovery وجود داشته باشد؛
- content و media به theme وابسته نمی‌شوند.

## جداول پیشنهادی هسته

| دامنه | جداول اولیه |
| --- | --- |
| هویت | `users`, `roles`, `permissions`, `role_user`, `permission_role`, `sessions` |
| محتوا | `posts`, `pages`, `categories`, `categorizables`, `revisions` |
| تعامل | `comments`, `messages` |
| رسانه | `media`, `media_usages` |
| سایت | `settings`, `menus`, `menu_items` |
| قالب | `themes`, `theme_settings` |
| عملیات | `schema_versions`, `operation_locks`, `audit_logs`, `diagnostic_runs` |
| انتشار | `core_releases`, `update_runs`, `update_files`, `backups` |
| آمار | `visit_logs` با retention و حداقل داده لازم |

این فهرست قرارداد طراحی است، نه schema نهایی. نام ستون‌ها، indexها، foreign keyها، collation و سیاست حذف در فاز توسعه هسته تصویب می‌شوند.

## نسخه‌بندی

هر فایل SQL باید شامل metadata زیر باشد:

```text
version: 0001
name: create_core_tables
requires: null
checksum: sha256:...
```

ثبت اجرا باید حداقل version، checksum، started_at، finished_at، status، release_id و error_code را نگه دارد. checksum فایل اجراشده با checksum ثبت‌شده مقایسه می‌شود تا فایل نسخه قبلی بی‌صدا تغییر نکند.

## سازگاری MySQL

- engine ترجیحی InnoDB؛
- charset پیش‌فرض `utf8mb4`؛
- زمان‌ها UTC در DB و تبدیل در نمایش؛
- indexها با درنظرگرفتن محدودیت طول MySQL و collation انتخاب شوند؛
- migrationهای طولانی باید مرحله‌ای و قابل resume باشند؛
- foreign key و transaction فقط در محدوده‌ای استفاده شوند که با نسخه هدف MySQL/MariaDB سازگار باشد.

## تفکیک داده سایت

محتوا، media، تنظیمات و themeهای نصب‌شده در release هسته قرار نمی‌گیرند. update باید فقط schemaهای core و فایل‌های allowlist‌شده را لمس کند. داده اختصاصی سایت امین seed یا fixture CMS نخواهد بود.
