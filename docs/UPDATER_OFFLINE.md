# دریافت آفلاین بسته

مسیر آفلاین برای پنل آینده طراحی شده و در این فاز route عمومی یا UI کامل ندارد. Controller آینده باید فایل upload را به `PackageAcquisitionService::acquireOffline` تحویل دهد؛ سرویس به MIME یا نام فایل اعتماد نمی‌کند، فایل را با نام تصادفی در storage خصوصی کپی و با همان موتور ZIP/Signature/Manifest اعتبارسنجی می‌کند.

فایل source نباید در document root باشد. حجم upload با `maxCompressedBytes` و محدودیت‌های PHP کنترل می‌شود، فضای آزاد پیش از کپی بررسی می‌گردد و فایل ناقص پذیرفته نمی‌شود. staging با operation id یکتا، mode `0700` و فایل‌های `0600` ساخته می‌شود.

پس از موفقیت، وضعیت پایدار operation `backup_pending` است و خروجی فقط package تأییدشده در staging خصوصی است. هیچ SQL، migration، backup، rollback یا جایگزینی فایل انجام نمی‌شود. خطا staging موقت را پاک می‌کند و state با error code کنترل‌شده باقی می‌ماند تا cleanup یا recovery انجام شود.
