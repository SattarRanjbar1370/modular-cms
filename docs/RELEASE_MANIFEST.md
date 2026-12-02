# قرارداد Release Manifest

Manifest یک قرارداد JSON نسخه‌دار است و قبل از اعتماد به هر release با `ReleaseManifest` اعتبارسنجی می‌شود. فیلدهای پایه عبارت‌اند از:

- `manifest_version`؛
- `product_id` و `version`؛
- `compatible_source_versions`؛
- `minimum_php`، `minimum_updater_version`، `required_php_extensions` و `compatible_database_versions`؛
- `source_schema_version` و `target_schema_version`؛
- `release_date` و `changelog`؛
- `files` شامل `path`، `size` و SHA-256 هر فایل؛
- `signature` شامل الگوریتم، `key_id` و مقدار امضا؛
- `database_changes`؛
- `deprecated_files`؛
- `protected_paths`.

مسیرهای فایل باید نسبی و فاقد `..`، drive letter، absolute path و NUL باشند. در نسخه فعلی فقط `manifest_version: 1` پذیرفته می‌شود و `target_schema_version` باید یک نسخه دقیق SemVer باشد. Manifest ناقص، checksum نامعتبر، مسیر ناامن، نسخه غیر-SemVer، tag ناسازگار یا امضای فاقد metadata رد می‌شود. checksum فقط صحت فایل را نشان می‌دهد و جایگزین امضای دیجیتال نیست.

در فاز ۴.۲ Manifest با Trust Store محلی و Ed25519 اعتبارسنجی و سپس با SHA-256 و اندازه فایل‌های ZIP تطبیق می‌شود؛ اجرای تغییرات دیتابیس همچنان به مرحله بعد موکول است. `key_id` برای چرخش کلید طراحی شده است: کلید جدید باید در یک پنجره اعتماد مستند و با حفظ کلید قبلی اضافه شود، سپس پس از پایان دوره انتقال کلید قدیمی revoke شود. هیچ کلید خصوصی در repository یا log قرار نمی‌گیرد.

`required_php_extensions` پیش از پذیرش بسته با افزونه‌های فعال محیط مقایسه می‌شود؛ نبود هر افزونه باعث رد کنترل سازگاری می‌شود.
