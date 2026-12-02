# امضای Release با Ed25519

## بایت‌های امضاشده

Manifest به‌صورت JSON decode می‌شود، کلیدهای associative آن به‌صورت بازگشتی با ترتیب بایت‌محور مرتب می‌شوند، ترتیب listها حفظ می‌شود و کلید `signature` حذف می‌گردد. نتیجه `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` با `JSON_THROW_ON_ERROR`، بدون newline افزوده، بایت‌های قطعی امضاشده هستند.

`Ed25519SignatureVerifier` همین قرارداد را با `sodium_crypto_sign_verify_detached` بررسی می‌کند. الگوریتم تنها `ed25519` است و مقدار امضا و public key باید Base64 استاندارد Sodium باشند.

Trust Store محلی با schema نسخه ۱ شامل `key_id`، `algorithm`، `public_key` و `status` است. فقط کلید `active` و الگوریتم `ed25519` پذیرفته می‌شود. Trust Store از مسیر خصوصی خوانده می‌شود و Manifest یا archive هیچ مجوزی برای تغییر آن ندارد.

برای چرخش کلید، کلید جدید با `key_id` متفاوت و status فعال به Trust Store تأییدشده اضافه می‌شود، در دوره انتقال هر دو کلید معتبر می‌مانند و سپس کلید قدیمی با status `revoked` غیرفعال می‌شود. جایگزینی خودکار Trust Store یا دریافت کلید از GitHub مجاز نیست.

کلید خصوصی فقط در محیط انتشار یا ابزار امن CI نگهداری می‌شود. ابزار محلی `updater/bin/generate-test-package.php` فقط برای package آزمایشی است و کلید خصوصی را روی دیسک ذخیره نمی‌کند؛ هیچ Release عمومی با آن تولید نمی‌شود.
