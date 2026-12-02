# قرارداد Release Manifest

Manifest یک قرارداد JSON نسخه‌دار است و قبل از اعتماد به هر release با `ReleaseManifest` اعتبارسنجی می‌شود. فیلدهای پایه عبارت‌اند از:

- `manifest_version`؛
- `product_id` و `version`؛
- `compatible_source_versions`؛
- `minimum_php` و `compatible_database_versions`؛
- `source_schema_version` و `target_schema_version`؛
- `release_date` و `changelog`؛
- `files` شامل `path`، `size` و SHA-256 هر فایل؛
- `signature` شامل الگوریتم، `key_id` و مقدار امضا؛
- `database_changes`؛
- `deprecated_files`؛
- `protected_paths`.

مسیرهای فایل باید نسبی و فاقد `..`، drive letter، absolute path و NUL باشند. Manifest ناقص، checksum نامعتبر، مسیر ناامن، نسخه غیر-SemVer یا امضای فاقد metadata رد می‌شود. checksum فقط صحت فایل را نشان می‌دهد و جایگزین امضای دیجیتال نیست.

در فاز ۴.۱ Manifest فقط کشف و اعتبارسنجی می‌شود؛ استخراج archive، تطبیق SHA-256 فایل‌های بسته، اعتبارسنجی امضای Ed25519 و اجرای تغییرات دیتابیس عمداً به مراحل بعدی موکول شده‌اند. `key_id` برای چرخش کلید طراحی شده است: کلید جدید باید در یک پنجره اعتماد مستند و با حفظ کلید قبلی اضافه شود، سپس پس از پایان دوره انتقال کلید قدیمی revoke شود. هیچ کلید خصوصی در repository یا log قرار نمی‌گیرد.
