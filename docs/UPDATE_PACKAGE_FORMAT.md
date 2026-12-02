# قالب بسته به‌روزرسانی

بسته ZIP دارای ساختار زیر است:

```text
manifest.json
app/...
config/...
...
```

`manifest.json` باید تنها یک‌بار در ریشه وجود داشته باشد. سایر فایل‌ها باید دقیقاً با `files` Manifest تطابق داشته باشند؛ فایل اضافه، حذف‌شده، تکراری، مسیر ناامن، checksum یا اندازه مغایر رد می‌شود.

قبل از استخراج، تعداد entryها، اندازه فشرده و بازشده، اندازه هر فایل، نسبت فشرده‌سازی، encryption flag، symlink، special file، hardlink، Zip Slip و فضای آزاد بررسی می‌شوند. استخراج با `getStream` در staging خصوصی و فایل‌های موقت تصادفی انجام می‌شود؛ `extractTo` و اجرای فایل‌های staging استفاده نمی‌شود.

Manifest ابتدا parse و با Trust Store محلی امضا می‌شود، سپس Protected Path Policy و سازگاری نسخه بررسی و بعد فایل‌ها به‌صورت chunked استخراج و SHA-256 می‌شوند. `manifest.json` خود نباید در فهرست فایل‌های عملیاتی باشد.

بسته شامل `.env`، `storage`، media، theme اختصاصی، backup، marker نصب، journal یا Trust Store نیست و حتی اگر Manifest آن‌ها را اعلام کند، policy محلی اجازه بازنویسی یا حذف نمی‌دهد.
