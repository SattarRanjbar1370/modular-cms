# الزامات امنیتی Updater

- عملیات آینده باید با مجوزهای موجود `updates.view` و `updates.execute` کنترل شوند؛ در این فاز route اجرایی وجود ندارد و ثبت Permission جدید یا bypass مجوز انجام نشده است.
- مقصدهای HTTP فقط HTTPS و دامنه‌های دقیق مجاز GitHub هستند؛ URL دارای userinfo، port ناشناخته، redirect یا host دیگر رد می‌شود تا SSRF به شبکه داخلی رخ ندهد.
- پاسخ GitHub، tag، asset و Manifest داده غیرقابل‌اعتماد هستند و پیش از استفاده schema، نسخه، سازگاری، مسیر و signature metadata بررسی می‌شوند.
- checksum جای امضای دیجیتال نیست. مرحله اجرای آینده باید trust store کلید عمومی، `key_id`، rotation و revoke را مستقل از archive اعتبارسنجی کند.
- هیچ کد، SQL، archive یا فایل دریافتی در فاز ۴.۱ اجرا نمی‌شود.
- Cache باید خارج از document root، بدون symlink و با نوشتن اتمیک نگه‌داری شود؛ داده cache شامل secret نیست.
- Audit فقط action، نتیجه، نسخه عمومی و وضعیت cache را ثبت می‌کند. token، کلید، رمز عبور، پاسخ خام API و مسیرهای خصوصی نباید log شوند.
- Downgrade به‌صورت پیش‌فرض انتخاب نمی‌شود و release ناسازگار یا فاقد Manifest معتبر رد می‌شود.
- در خطای API، timeout، rate limit یا آفلاین‌بودن، سایت و نصاب نباید fail-open یا وارد حالت maintenance شوند.
- قفل، backup، signature verification، staging، SQL migration و recovery واقعی بخشی از فازهای بعدی هستند و تا تکمیل قراردادهای مستقل نباید فعال شوند.
