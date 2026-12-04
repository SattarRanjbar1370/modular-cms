# اجرای Update و Rollback — فاز ۴.۳.۲

## محدوده

این فاز موتور مستقل اجرای بسته را تکمیل می‌کند. رابط گرافیکی، انتشار Release و استقرار روی هاست انجام نمی‌شود. سرویس‌ها به‌صورت قابل تزریق طراحی شده‌اند تا پنل مدیریت آینده فقط فرمان را صادر کند و منطق امنیتی در Service باقی بماند.

## ترتیب عملیات

1. Operation باید در `backup_pending` یا `ready` باشد و قفل عملیات گرفته شود.
2. Diagnostics و preflight واقعی PDO اجرا می‌شوند؛ وضعیت مرورگر یا state قابل‌ویرایش به‌تنهایی معتبر نیست.
3. امضا، Manifest، staging، checksum، نسخه نصب‌شده، عدم downgrade و SQL History دوباره بررسی می‌شوند.
4. Maintenance انحصاری فایل و advisory lock دیتابیس گرفته می‌شود.
5. Backup کامل فایل‌ها و دیتابیس تهیه و با Manifest و checksum verify می‌شود.
6. فایل‌ها با `FilesystemFileApplier` به‌صورت جریانی و اتمیک جایگزین می‌شوند و فایل‌های منسوخ فقط در مسیر مجاز حذف می‌شوند.
7. `InstallerSchemaUpdateRunner` همان SQL Runner نسخه‌دار را با کاتالوگ هسته و SQLهای package اجرا می‌کند.
8. وضعیت به `health_check` می‌رود و نسخه canonical، دیتابیس، SQL History و فایل‌های ضروری بررسی می‌شوند.
9. فقط پس از موفقیت کامل، state به `completed` می‌رود و Maintenance آزاد می‌شود.

هر شکست پس از آماده‌شدن Backup به `recovery_required` می‌رود و Rollback خودکار فایل و دیتابیس را اجرا می‌کند. اگر Rollback موفق باشد state `rolled_back` است. اگر Recovery شکست بخورد، backup حذف نمی‌شود، state در `recovery_required` با `recovery_failed` می‌ماند و Maintenance marker باقی می‌ماند تا `recoverInterrupted` در اجرای بعدی استفاده شود.

## مسیرها و داده‌های محافظت‌شده

فایل‌های package از staging خصوصی خوانده می‌شوند. `.env` و APP_KEY، storage، media، theme، state، backup و Trust Store از مسیر جایگزینی Protected Path Policy هستند. فهرست `removable_files` در backup، فایل‌های جدیدی را که در Rollback باید با تطبیق size و SHA-256 حذف شوند ثبت می‌کند. `public/` و `public_html/` به Document Root واقعی resolve می‌شوند و backup/staging هرگز در آن قرار نمی‌گیرند.

## هماهنگی نوشتن

مسیرهای mutating API و نشست‌های احراز‌شده از Middleware `maintenance.write` استفاده می‌کنند. در زمان Apply پاسخ 503 با `Retry-After` برمی‌گردد. هر job یا سرویس نوشتن غیر HTTP باید در قرارداد داخلی خود از `MaintenanceCoordinator::withWrite` استفاده کند؛ اجرای Apply بدون این هماهنگی می‌تواند snapshot را ناسازگار کند و مجاز نیست.

## محدودیت‌های فعلی

- اجرای بسته واقعی فقط پس از تأیید محیط و از طریق caller مجاز است؛ endpoint عمومی Apply یا UI در این فاز ساخته نشده است.
- تست MySQL باید روی دیتابیس آزمایشی مستقل انجام شود؛ `modular_cms_local`، `.env` اصلی و APP_KEY اصلی نباید تغییر کنند.
- MySQL DDL کاملاً transaction-safe نیست؛ بنابراین backup معتبر و وضعیت پایدار Recovery مرجع نهایی Rollback هستند.
