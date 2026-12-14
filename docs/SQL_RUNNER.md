# SQL Runner مستقل

## کاتالوگ نسخه‌ها

منبع رسمی schema، فایل‌های شماره‌گذاری‌شده در `database/versions/` است. کاتالوگ فقط فایل‌های با الگوی `0001_*.sql` تا `000N_*.sql` را می‌پذیرد، symlink را رد می‌کند، checksum SHA-256 می‌سازد و وجود نسخه تکراری، گمشده یا خارج از ترتیب را خطا می‌داند.

هیچ SQL از request، URL، دیتابیس یا مسیر قابل انتخاب کاربر خوانده نمی‌شود.

## تاریخچه اجرا

جدول `cms_schema_versions` به‌صورت مستقل توسط Runner ساخته می‌شود و برای هر نسخه این اطلاعات را نگه می‌دارد:

- شماره و نام فایل؛
- checksum مورد انتظار؛
- وضعیت `pending`، `running`، `applied`، `failed` یا `recovery_required`؛
- زمان شروع و پایان؛
- مدت اجرا و کد خطای پاک‌سازی‌شده.

برای نسخه‌ای که `applied` است، checksum و postcondition دوباره بررسی می‌شود. تغییر checksum نسخه اجراشده هرگز پذیرفته نمی‌شود. نسخه ناشناس، status نامعتبر، رکورد terminal بدون زمان پایان و applied خارج از ترتیب رد می‌شوند.

## اجرای امن و recovery

Runner ابتدا Diagnostics، marker نصب، قفل‌ها، کاتالوگ، history و preflight ساختار را بررسی می‌کند؛ سپس هر نسخه را در transaction منطقی خودش اجرا و postcondition آن را بررسی می‌کند. به‌دلیل implicit commit بعضی DDLهای MySQL، rollback عمومی برای DDL فرض نمی‌شود. در شکست، وضعیت `recovery_required` ثبت می‌شود و اجرای بعدی فقط همان نسخه ناقص را با preflight و رفتار idempotent ادامه می‌دهد. شکست پیش از اجرای SQL با وضعیت `failed` قابل تشخیص است.

نسخه‌های ۰۰۰۴ و ۰۰۰۵ ستون‌های افزایشی دارند. Runner پیش از اجرای `ALTER TABLE ... ADD COLUMN` وجود ستون را بررسی می‌کند تا اجرای مجدد، خطای duplicate یا حذف داده ایجاد نکند.

اجرای دوباره نسخه‌های موفق، داده‌ای را حذف نمی‌کند و به‌صورت `already_applied` گزارش می‌شود. اجرای Runner به‌تنهایی marker نصب واقعی را فعال نمی‌کند.

قبل از هر نسخه، قرارداد schema مستقل، شامل نوع و nullable ستون‌ها، default، کلیدها، Indexهای ضروری، Foreign Key و Check Constraintهای لازم تطبیق داده می‌شود. جدول هم‌نام ناقص یا مغایر هرگز با `CREATE TABLE IF NOT EXISTS` معتبر تلقی نمی‌شود.

SQL نسخه 0009 ایندکس checksum رسانه را اضافه می‌کند. در recovery، اگر عملیات DDL ایندکس را ساخته باشد ولی تاریخچه هنوز `applied` نشده باشد، Runner با قرارداد `SchemaContract` وجود ایندکس لازم را preflight می‌کند، دستور DDL تکراری را رد می‌کند و فقط پس از موفقیت postcondition تاریخچه را `applied` می‌سازد.
