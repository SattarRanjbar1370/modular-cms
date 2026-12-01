# معماری موتور قالب

## هدف

قالب، ظاهر و تجربه یک سایت است؛ CMS Core، داده، migration و user secrets نیست. تغییر یا update قالب نباید محتوا را حذف یا schema هسته را overwrite کند.

## قرارداد بسته قالب

```text
themes/<theme-slug>/
  theme.json
  resources/views/
  resources/assets/
  config/
  public/
  screenshots/
```

`theme.json` باید name، slug، version، author، license، engine_version، min_core_version، supported_locales، supports_rtl و settings schema را اعلام کند. فایل PHP قالب نباید خارج از sandbox قرارداد به core دسترسی مستقیم داشته باشد.

## چرخه عمر

- نصب و اعتبارسنجی manifest؛
- فعال‌سازی فقط پس از compatibility check؛
- preview با session/URL موقت و بدون تغییر قالب فعال؛
- ذخیره تنظیمات در `theme_settings` یا namespace قالب؛
- update مستقل از core؛
- rollback به نسخه قبلی در صورت شکست؛
- حذف فقط پس از اطمینان از فعال نبودن و عدم حذف content/media.

## تنظیمات و RTL

تنظیمات نمونه شامل رنگ، فونت، logo، layout و گزینه‌های قابل پیکربندی است. مقدارها باید schema validation، default و reset امن داشته باشند. قرارداد خروجی باید `dir=rtl`، locale فارسی، fallback انگلیسی و responsive breakpoints را پشتیبانی کند.

## عدم وابستگی به محتوا

قالب با شناسه‌های معنایی، query/service و view model داده می‌گیرد؛ به ID ثابت، نام سایت امین، جدول اختصاصی legacy یا مسیر upload خاص وابسته نمی‌شود. مهاجرت از قالب به قالب دیگر باید posts، pages، comments، media metadata و settings core را حفظ کند.

## خارج از فاز اول

طراحی گرافیکی قالب، صفحه‌ساز، marketplace، block editor و asset pipeline قالب در این فاز ساخته نمی‌شوند؛ فقط قرارداد و مرز ایزوله آن‌ها ثبت شده است.
