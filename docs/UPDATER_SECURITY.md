# الزامات امنیتی Updater

- عملیات آینده باید با مجوزهای موجود `updates.view` و `updates.execute` کنترل شوند؛ در این فاز route اجرایی وجود ندارد و ثبت Permission جدید یا bypass مجوز انجام نشده است.
- مقصدهای HTTP فقط HTTPS و دامنه‌های دقیق مجاز GitHub هستند؛ URL دارای userinfo، port ناشناخته، redirect یا host دیگر رد می‌شود تا SSRF به شبکه داخلی رخ ندهد.
- پاسخ GitHub، tag، asset و Manifest داده غیرقابل‌اعتماد هستند و پیش از استفاده schema، نسخه، سازگاری، مسیر و signature metadata بررسی می‌شوند.
- checksum جای امضای دیجیتال نیست. فاز ۴.۲ امضای Ed25519 با Sodium، Trust Store محلی و بایت‌های canonical مستندشده را الزام می‌کند؛ کلید ناشناخته/لغوشده و الگوریتم دیگر رد می‌شود.
- هیچ کد، SQL یا فایل دریافتی اجرا نمی‌شود و ZIP فقط در staging خصوصی استخراج می‌شود.
- ZIP با سقف تعداد فایل، اندازه فشرده/بازشده، نسبت فشرده‌سازی، encryption، symlink، special file، hardlink، Zip Slip و checksum/size کنترل می‌شود.
- مسیرهای `.env`، `storage`، media، theme اختصاصی، backup، marker، journal و Trust Store تحت policy محلی محافظت می‌شوند؛ Manifest نمی‌تواند policy را کاهش دهد.
- Cache باید خارج از document root، بدون symlink و با نوشتن اتمیک نگه‌داری شود؛ داده cache شامل secret نیست.
- Audit فقط action، نتیجه، نسخه عمومی و وضعیت cache را ثبت می‌کند. token، کلید، رمز عبور، پاسخ خام API و مسیرهای خصوصی نباید log شوند.
- Downgrade به‌صورت پیش‌فرض انتخاب نمی‌شود و release ناسازگار یا فاقد Manifest معتبر رد می‌شود.
- اگر نسخه واقعی دیتابیس یا SQL history معتبر در دسترس نباشد، package حتی با Manifest ظاهراً سازگار پذیرفته نمی‌شود؛ نسخه Schema باید با `EnvironmentPreflight` و کاتالوگ نصب تطبیق داده شود.
- در خطای API، timeout، rate limit یا آفلاین‌بودن، سایت و نصاب نباید fail-open یا وارد حالت maintenance شوند.
- قفل دریافت، signature verification و staging در فاز ۴.۲ فعال‌اند. در فازهای ۴.۳.۱ و ۴.۳.۲ قفل مشترک Backup/Recovery، preflight واقعی دیتابیس، اعتبارسنجی مجدد package، checksum backup، Apply و Rollback فعال شده‌اند؛ اجرای SQL فقط از Runner نسخه‌دار و package تأییدشده انجام می‌شود.
- نتیجه Diagnostics یا SQL History که از مرورگر، session یا state قابل‌ویرایش آمده باشد برای Backup یا Apply معتبر نیست؛ `DatabaseUpdateEnvironmentPreflight` باید مستقیماً از PDO و کاتالوگ نسخه‌ها شواهد بسازد.
- Document Root از `DOCUMENT_ROOT` یا ساختارهای شناخته‌شده `public/` و cPanel `public_html/` تشخیص داده می‌شود. مسیر backup، state، staging و فایل‌های حساس باید خارج از آن باشند و symlink یا hardlink پذیرفته نیست.
- Manifest backup شامل operation id، نسخه core/schema، فایل‌ها، اندازه، mode، SHA-256 و metadata دیتابیس است. قبل از `ready` و قبل از Recovery همه این موارد دوباره بررسی می‌شوند.
- backup خصوصی است و مسیر آن، dump SQL یا مقدار `.env` نباید در Audit یا پاسخ عمومی ثبت شود. backup ناقص، دستکاری‌شده، متعلق به operation دیگر یا دارای path traversal رد می‌شود.
- Recovery به دیتابیس مقصدی غیر از دیتابیس اتصال‌شده اجازه اجرا نمی‌دهد؛ در شکست یا قطع فرایند، وضعیت `recovery_required` و Maintenance marker باقی می‌ماند و فقط از backup معتبر retry می‌شود؛ داده‌ای برای «ادامه خودکار» حدس زده نمی‌شود.
