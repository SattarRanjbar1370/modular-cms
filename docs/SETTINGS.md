# Settings Service

## محدوده

Settings Service زیرساخت مشترک هسته Modular CMS است. تنظیمات سایت و namespace ماژول‌ها را نگه‌داری می‌کند، اما تنظیمات قالب در این مرحله عمداً خارج از آن است و به موتور قالب مرحله ۶ تعلق دارد.

تنظیمات پیش‌فرض هسته در `App\Support\CoreSettingsCatalog` تعریف می‌شوند و `CoreSettingsSeeder` آن‌ها را بدون بازنویسی مقدار فعلی ثبت یا همگام می‌کند.

## تنظیمات هسته

تنظیمات اولیه شامل `site.*` برای عنوان، توضیحات، زبان، منطقه زمانی، اطلاعات تماس و وضعیت فعال بودن سایت و `seo.*` برای عنوان، توضیح و robots directive هستند. کلیدها namespaceدار و یکتا هستند.

هر تنظیم نوع، مقدار پیش‌فرض، قواعد اعتبارسنجی، توضیح و سطح visibility دارد. نوع‌های فعلی `string`، `text`، `email`، `timezone`، `integer`، `boolean` و `json` هستند. کلید کامل همیشه با قالب `namespace.name` ذخیره و جست‌وجو می‌شود؛ برای مثال `site.title` یا `module:gallery.enabled`.

## امنیت و مالکیت

- مشاهده و ویرایش API به‌ترتیب به `settings.view` و `settings.update` نیاز دارد؛ این بررسی هم در middleware و هم در `SettingsService` انجام می‌شود.
- Agent می‌تواند تنظیمات عمومی را با مجوز معتبر بخواند یا تغییر دهد.
- تنظیمات private فقط برای owner قابل مشاهده و تغییر هستند؛ Agent حتی با `settings.view` آن‌ها را نمی‌بیند.
- تنظیمات sensitive با Laravel Encryption ذخیره می‌شوند و API مقدار خام آن‌ها را برنمی‌گرداند.
- `APP_KEY` و کلیدهای زیرساختی از Settings API قابل ثبت یا تغییر نیستند.
- مقدار خام در Audit Log، Security Event و تاریخچه تنظیمات ثبت نمی‌شود؛ برای تنظیمات عادی hash و metadata غیرحساس ذخیره می‌شود و برای تنظیمات sensitive فقط وقوع تغییر و metadata غیرحساس ثبت می‌گردد.

## API

مسیرها زیر `/api/v1` و پشت احراز هویت Human/Agent قرار دارند:

- `GET /settings` — فهرست تنظیمات مجاز؛ پارامتر اختیاری `namespace` دارد.
- `GET /settings/{key}` — مشاهده یک تنظیم مجاز.
- `PUT /settings/{key}` با بدنه `{ "value": ... }` — اعتبارسنجی و تغییر تنظیم.

پاسخ تنظیمات sensitive مقدار `value: null` و وضعیت `is_configured` را ارائه می‌کند. API از mass assignment استفاده نمی‌کند و type/validation را از تعریف ثبت‌شده تنظیم می‌گیرد.

## Cache و تاریخچه

خواندن تنظیمات public با Cache انجام می‌شود. پس از هر تغییر، کلید همان تنظیم حذف می‌شود و رویداد `SettingChanged` dispatch می‌گردد. جدول `setting_changes` فقط hash مقدار قبلی و جدید، actor، نوع، زمان و metadata غیرحساس را نگه می‌دارد.
