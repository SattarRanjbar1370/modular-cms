## Unreleased
- Phase 5.8 acceptance: connect independent updater operation revisions to the central permission-filtered feed; complete local additive migrations after verified private backup, two-session browser synchronization and real limited-Agent HTTP acceptance with token revocation.
- Phase 5.8: introduce a shared neutral admin design system, local outline navigation icons, light/dark/system appearance, responsive stacked tables, keyboard focus and reduced-motion support. Connect the primary content action to the existing editor.
- Phase 5.7: add a permission-filtered audit-backed change feed for the web panel and API actors, real dashboard summary counts, local connection status, and adaptive polling with idle, hidden-tab, offline, retry-backoff, stale-response, and unsaved-form protection.
- Phase 5.5/5.6: implemented permissioned comments and moderation, contact inbox with internal replies and event history, additive schema 0010, SPA community workspaces, central settings workspace, system health/module overview, updater status surface, permissioned GitHub release discovery with private cache, operation/backup/recovery summaries, and robot API guidance.
- Phase 5.4.4: deduplicate by indexed library-wide SHA-256 only when the caller can view the matching asset; stream original/optimized/thumbnail files, preflight estimated GD memory, calculate library storage from media records, and block media deletion while referenced by content, gallery items or gallery covers. Add SQL/migration 0009 and schema 0.9.0.
- Phase 5.4.3: connect the local media picker and upload flow to Tiptap, add the atomic gallery node and in-editor gallery creation, synchronize media/gallery references across draft, published and revision snapshots, and render public galleries with private-image filtering and local lightbox support.
- Phase 5.4.2: add ordered image galleries, same-origin API, permission checks, metadata, layout options, preview and reference-safe deletion; schema 0.8.0 / SQL 0008.
- Phase 5.4.1: add private media library, validated multi-upload, image derivatives, metadata and permissioned APIs.

# تغییرات

## Unreleased — Phase 5.3.4 Content Acceptance — 2026-12-06

### Fixed

- تاریخ `lastmod` در sitemap و `dateModified` در JSON-LD اکنون از snapshot منتشرشده می‌آید؛ ویرایش‌های پیش‌نویس تاریخ عمومی را جلو نمی‌برند.
- تست پذیرش round-trip شامل جدول، جهت RTL و رنگ مجاز را به خروجی عمومی افزود.

### Deferred

- صفحات عمومی archive دسته‌بندی و برچسب به محدوده طراحی قالب در فاز ۶ افزوده شدند.

## Unreleased — Phase 5.3.3 SEO Management — 2026-12-06

### Added

- ویرایش metadata، Canonical، robots و Open Graph مطالب، صفحات، دسته‌بندی‌ها و برچسب‌ها؛
- preview نتیجه جست‌وجو و شمارنده طول عنوان/توضیح در تب SEO ویرایشگر؛
- خروجی metadata، Twitter Cards و JSON-LD امن در صفحات عمومی، به‌همراه `/robots.txt` و sitemap جریانی؛
- ریدایرکت دائمی نامک قدیمی پس از انتشار و تخت‌کردن زنجیره تغییرنام‌ها؛
- SQL نسخه 0006 و افزایش schema به `0.6.0`، بدون تغییر فایل‌های SQL قبلی.

### Security

- مجوزهای جداگانه `seo-update` برای محتوای taxonomy و محتوا؛ اعتبارسنجی URLها و directiveها؛ escape داده‌های SEO و JSON-LD؛ sitemap فقط برای snapshot قابل ایندکس با canonical هم‌دامنه.

### Deferred

- انتخابگر رسانه و archive عمومی taxonomy به مرحله ۵.۴ واگذار شد.

## Unreleased — Phase 5.3.2 Editor Responsive UI — 2026-12-06

### Changed

- واضح‌ترشدن نمادهای گروه‌های اصلی و منوی ابزار تکمیلی؛ بسته‌شدن منوی موبایل با کلیک بیرون یا کلید Escape؛
- یکسان‌شدن پس‌زمینه دکمه‌ها با نوار ابزار و جمع‌شدن فاصله‌های گروه‌ها با دسترسی سریع به فهرست شماره‌دار و تراز راست؛
- محدودسازی منبع اسکرول افقی به جدول‌های عریض، گروه‌بندی toolbar، SVG محلی با Tooltip فارسی، منوی ابزار تکمیلی موبایل و sticky actions؛
- افزایش مکث autosave پیش‌نویس به ۵ ثانیه و دسترسی سریع انتشار برای کاربران مجاز.

## Unreleased — Phase 5.3.2 Tiptap Editor — 2026-12-06

### Added

- ویرایش تمام‌صفحه SPA برای مطلب/صفحه با چهار تب محتوا، جزئیات، SEO placeholder و تاریخچه؛
- bundle محلی Tiptap و ابزارهای تیتر، قالب‌بندی، رنگ/تراز، فهرست، جدول، لینک، تصویر، نقل‌قول، کد، جهت نوشتار و Undo/Redo؛
- شمارش واژه، زمان مطالعه، autosave فقط برای draft تغییریافته و نمایش وضعیت ذخیره؛
- کنترل ضروری bundle و npm audit در GitHub Actions.

### Security

- Sanitizer محتوا فقط رنگ هگز، تراز مجاز و جهت نوشتار RTL/LTR/auto را می‌پذیرد و CSS دیگر را حذف می‌کند؛ preview متن خام را به‌عنوان متن نشان می‌دهد.

### Deferred

- تنظیمات عملیاتی SEO و انتخابگر کامل رسانه برای فاز ۵.۳.۳ باقی می‌مانند.

## Unreleased — Phase 5.3.1 Content Management — 2026-12-06

### Added

- رابط SPA مدیریت مطالب و صفحات با فهرست مجاز، جست‌وجو، وضعیت، صفحه‌بندی، فرم، پیش‌نمایش، تاریخچه و بازیابی revision؛
- انتشار زمان‌بندی‌شده، تکثیر به‌صورت پیش‌نویس، زباله‌دان، بازیابی، حذف دائمی و عملیات گروهی با استفاده از ContentService؛
- مدیریت دسته‌بندی و برچسب با شمارش مطالب مرتبط و ورودی والد برای دسته‌بندی سلسله‌مراتبی؛
- نمایش جدولی در دسکتاپ و کارتی در موبایل، با Loading موضعی و پیام‌های Toast موجود؛
- مسیرهای مدیریت محتوا با نشست وب، مجوزهای مؤثر و CSRF، متصل به Controller و Serviceهای موجود.

### Changed

- پشتیبانی فهرست سرویس محتوا از زباله‌دان با حفظ فیلترهای وضعیت، سطح دسترسی و Resource Scope؛
- مستند شدن تفکیک ۵.۳.۱ از ویرایشگر Tiptap، SEO و انتخابگر رسانه ۵.۳.۲ و اصل نبود وابستگی اجرایی به منابع خارجی.

### Tests

- تست‌های Feature جدید برای مدیریت session، scope فهرست، Taxonomy و شمارنده ارتباط‌ها، ساختار والد، revision، تکثیر، زباله‌دان/بازیابی/حذف دائمی و مجوزها.

## Unreleased — Phase 5.2 Identity & Access UI — 2026-12-05

### Added

- پنل SPA برای مدیریت Humanها و Agentها، نقش‌ها، مجوزهای جزئی، توکن‌های API، نشست‌ها، TOTP و گزارش‌های امنیتی؛
- اتصال عملیات به سرویس‌ها و مجوزهای سمت سرور موجود، با نمایش یک‌باره توکن خام، انقضا، لغو و چرخش؛
- فونت محلی Vazirmatn همراه مجوز SIL OFL 1.1؛
- آزمون‌های ضروری برای فهرست امن، ایجاد حساب، سقف مجوزها و منع دسترسی کاربران فاقد مجوز.

### Changed

- اصلاح ترتیب نقشه راه: مرحله ۵.۲ هویت و دسترسی و مرحله ۵.۳ مدیریت محتوا.
- افزودن وضعیت فعال‌بودن TOTP به پاسخ هویت احراز‌شده برای نمایش آن در پنل.
- اصلاح اتصال عنوان سند در پوسته تا ناوبری SPA و بارگذاری اولیه پنل کاربران اجرا شود.
- تکمیل صفحه‌بندی کاربران، Agentها و توکن‌ها؛ محافظت فرم‌های هویت در ناوبری تاریخچه؛ نادیده‌گرفتن پاسخ‌های قدیمی تب‌ها؛
- انتقال منوی موبایل به چپ و بستن آن با کلیک بیرون یا Escape؛ اصلاح نمایش آیکن تم در دسکتاپ.

## Unreleased — Phase 5.1 Admin Panel Shell — 2026-12-05

### UI refinements

- جایگزینی نشانه‌های متنی ناهمگون با مجموعه SVG محلی یکپارچه برای ناوبری، داشبورد و کنترل‌های پنل؛
- اعمال تم روشن در سطح سند و پس‌زمینه کلی، و نمایش نماد خورشید/ماه متناسب با تم؛
- بازطراحی دکمه خروج با آیکن و حالت تعاملی هماهنگ با رنگ‌های پنل.
- افزایش حدود ۱٫۵ برابری اندازه آیکن‌های ناوبری، داشبورد و کنترل‌ها همراه با تنظیم محفظه‌ها برای جلوگیری از برش.

### Added

- مسیر `/admin` با پوسته ثابت RTL، داشبورد پایه و دسترسی مبتنی بر مجوزهای مؤثر؛
- سایدبار جمع‌شونده دسکتاپ، ناوبری پایین موبایل، منوی بیشتر و پشتیبانی واکنش‌گرا؛
- تم روشن/تاریک با حفظ انتخاب کاربر، Toast، loading/duplicate-submit hooks، هشدار فرم ناتمام و dialog تأیید؛
- ناوبری درون‌پوسته با History API و event bus مرکزی، بدون فعال‌سازی Adaptive Polling؛
- assetهای محلی `public/admin-assets` و حذف وابستگی فونت خارجی از Vite.
- محوشدن خودکار Toast و قرارداد فعال تأیید عملیات/خروج از فرم ذخیره‌نشده.
- صفحه ورود RTL، اتصال به احراز هویت موجود، خروج AJAX با CSRF و فرمان امن ساخت Owner آزمایشی فقط برای محیط local.
- رفع ۴۰۴ مسیر `/admin` با انتقال assetها از `public/admin` به `public/admin-assets` برای جلوگیری از تداخل PHP built-in server با Router لاراول.

### Tests

- تست دسترسی Owner، فیلتر منو بر اساس مجوز، رد حساب فاقد مجوز پنل و قراردادهای History/Theme/Toast؛
- تست هدایت مهمان به `/login`، ساخت تنها یک Owner محلی و قرارداد خروج نشست؛
- بررسی مسیرهای responsive و پیش‌نمایش محلی در مستندات `docs/ADMIN_PANEL.md`.

### Deferred

- CRUD تخصصی مطالب، کاربران، رسانه، پیام‌ها و تنظیمات به زیرمرحله‌های بعدی فاز پنجم موکول شد.

## Unreleased — Phase 4.4 Final Update Engine Acceptance — 2026-12-05

### Security

- بکاپ وضعیت `ready` پیش از Apply دوباره از داده فعلی ساخته می‌شود تا اطلاعات جدید کاربران در Rollback از بین نرود؛
- امضا و محتوای بسته یک‌بار دیگر بلافاصله پیش از اجرای SQL اعتبارسنجی می‌شوند؛
- Health Check پس از به‌روزرسانی علاوه بر فایل‌ها، bootstrap واقعی Laravel را اجرا می‌کند؛
- مسیرهای نوشتن احراز هویت و فرمان انتشار محتوای زمان‌بندی‌شده با Maintenance هماهنگ شدند؛
- هشدار رمز MySQL از دستورات آماده‌سازی CI حذف شد و هشدارهای PHPUnit در CI به خطای قابل‌مشاهده تبدیل شدند.

### Tests

- سناریوی شکست و Rollback اکنون تازه‌ترین داده کاربر را در برابر بکاپ قدیمی بررسی می‌کند؛
- سه سناریوی پذیرش: Apply موفق، Rollback کامل و بازیابی پس از قطع عملیات در CI اجرا می‌شوند.

## Unreleased — Phase 4.3.2 Update Apply and Rollback — 2026-12-05

### Added

- `UpdateApplyService` برای اجرای مرحله‌ای Apply از `backup_pending/ready` تا `completed` با state پایدار؛
- نگه‌داری یک قفل عملیات و Maintenance lease مشترک در تمام بازه Backup، جایگزینی فایل، SQL و Health Check؛
- `FilesystemFileApplier` با بررسی مجدد checksum، جایگزینی اتمیک، حذف کنترل‌شده فایل‌های منسوخ و پشتیبانی از Document Root مستقل `public_html`؛
- اتصال اجرای migration به `SqlRunner` موجود با کاتالوگ ترکیبی SQL هسته و package؛
- `DatabaseUpdateEnvironmentPreflight` و `DefaultUpdateHealthChecker` برای Diagnostics، دیتابیس، History، نسخه canonical و بررسی سلامت پس از Apply؛
- Middleware `maintenance.write` برای هماهنگی مسیرهای نوشتن API و نشست‌های احراز‌شده با Maintenance؛
- recovery پس از قطع در وضعیت‌های `applying` و `health_check` و حفظ marker در شکست Recovery.

### Security

- رد downgrade یا نسخه تکراری، Manifest/بسته تغییرکرده و SQL History نامعتبر پیش از شروع تغییر؛
- حفظ `.env`، APP_KEY، storage، رسانه، theme، state و backup خارج از محدوده جایگزینی؛
- رد Apply هم‌زمان و مسدودسازی نوشتن‌های HTTP هنگام Maintenance با پاسخ کنترل‌شده 503؛
- حفظ backup معتبر و Maintenance marker در شکست بازیابی برای جلوگیری از ادامه ناامن.

### Tests

- سناریوهای Apply موفق، شکست فایل، شکست SQL، شکست Health و recovery از state قطع‌شده با دیتابیس MySQL ایزوله؛
- تست حفظ داده دیتابیس، فایل قبلی و APP_KEY، به‌همراه تست مسیر `public_html` در سرویس فایل؛
- اجرای تست کامل پروژه، Syntax و Pint؛ تست‌های MySQL/ZIP در CI مستقل اجرا می‌شوند.

## Unreleased — Phase 4.3.1 Backup and Recovery — 2026-12-05

### Added

- اتصال `EnvironmentPreflight` به preflight واقعی MySQL، قرارداد schema و تاریخچه `cms_schema_versions`؛
- تشخیص Document Root واقعی برای `public/` و ساختار مستقل cPanel با `public_html/`؛
- `BackupService` و `PdoDatabaseBackup` برای snapshot خصوصی فایل‌ها و دیتابیس بدون SSH یا `mysqldump`؛
- Manifest نسخه‌دار backup با operation id، نسخه core/schema، اندازه، mode، SHA-256 و metadata دیتابیس؛
- `BackupHealthChecker`، `FileRecovery` و `RecoveryService` برای بازیابی فقط از backup معتبر؛
- وضعیت پایدار `backup_pending -> ready` و `ready -> recovery_required -> rolled_back` با قفل مشترک و recovery پس از قطع عملیات.
- Maintenance انحصاری با file lock و MySQL advisory lock برای جلوگیری از نوشتن هم‌زمان در snapshot؛
- پردازش تدریجی SQL در Backup/Restore، برآورد فضای واقعی و رد View/Triggerهای پشتیبانی‌نشده؛
- ثبت `removable_files`، بازیابی مسیر واقعی `public_html` و حذف فایل جدید فقط با تطبیق checksum؛
- امکان retry امن Recovery پس از قطع عملیات با حفظ APP_KEY و مسیرهای حساس.

### Security

- اعتبارسنجی مجدد package قبل از شروع backup و جلوگیری از کاهش Protected Path Policy؛
- رد backup ناقص، دستکاری‌شده، دارای symlink/path traversal یا متعلق به operation دیگر؛
- تطبیق نام دیتابیس با `SELECT DATABASE()` و عدم ثبت dump، APP_KEY یا تنظیمات حساس در log؛
- جداسازی backup، state و staging از Document Root و پشتیبانی صریح از cPanel `public_html`.

### Tests

- تست MySQL ایزوله برای snapshot و restore دیتابیس و فایل؛
- تست روابط، NULL، متن فارسی، داده باینری، Maintenance، SQL streaming، فایل‌های حذف‌شده/جدید و public_html مستقل؛
- تست شکست کمبود فضا، health check و حفظ وضعیت `recovery_required`؛
- تست اتصال preflight Updater به schema و SQL History واقعی؛
- اجرای همان تست‌ها در CI با دیتابیس مستقل `modular_cms_backup_test`.

## Unreleased — Phase 4.2 Secure Package Acquisition — 2026-12-02

### Added

- دریافت online جریانی از GitHub و دریافت offline با موتور مشترک اعتبارسنجی؛
- Trust Store محلی و اعتبارسنجی واقعی امضای Ed25519 با Sodium؛
- ZIP validator برای Zip Slip، ZIP Bomb، symlink، special file، encryption، hardlink، checksum و size؛
- staging خصوصی، operation lock، state اتمیک و مسیرهای `downloading`، `receiving_upload`، `verifying` و `backup_pending`؛
- ابزار محلی ساخت package آزمایشی در `updater/bin/generate-test-package.php`.

### Security

- Path Validator قابل استفاده مشترک برای Manifest، ZIP و staging با قواعد portable Windows/Linux؛
- TLS peer/name verification، redirect محدود به hostهای GitHub و عدم انتقال credential به مقصد redirect؛
- Protected Path Policy مستقل از Manifest برای `.env`، storage، backup، marker، journal و Trust Store؛
- عدم نصب، اجرای کد، اجرای SQL، backup یا جایگزینی فایل عملیاتی در این فاز.

### Tests

- تست بسته معتبر online/offline، Ed25519، کلید ناشناخته، فایل دستکاری‌شده، مسیر محافظت‌شده، Zip Slip و staging خصوصی با پاسخ‌های کاملاً محلی.

## Unreleased — Phase 4.1 Updater Architecture — 2026-12-02

### Added

- منبع واحد نسخه در `config/version.php` برای هسته، schema، نصاب، Updater، ماژول و قالب؛
- قرارداد مستقل `updater/` برای SemVer، Release Manifest، GitHub Provider، Cache، Audit و State Machine؛
- کشف نسخه با stable/prerelease، سازگاری PHP/schema/database و جلوگیری از downgrade؛
- allowlist دامنه و transport مستقل بدون وابستگی به Laravel، Composer، Artisan یا Node.js در زمان اجرا.

### Security

- رد Manifest ناقص، مسیرهای traversal، checksum نامعتبر و signature metadata ناقص؛
- محدودسازی درخواست‌های GitHub به HTTPS و hostهای مجاز، بدون redirect و بدون اجرای payload؛
- Cache اتمیک خارج از document root و عدم ثبت اطلاعات حساس در Audit؛
- تعریف trust/key rotation و اجرای واقعی signature، backup و apply برای فازهای بعد.

### Tests

- تست SemVer، canonical catalog، Manifest، prerelease، Provider، cache، offline failure، downgrade و state transition با پاسخ‌های شبیه‌سازی‌شده.

## Unreleased — Phase 3.4 Installer Final Acceptance — 2026-12-02

### Security and Validation

- جلوگیری از عبور یک درخواست remote با جعل `HTTP_HOST=localhost` در مسیرهای حساس نصب؛
- قفل ماندن نصب تکمیل‌شده حتی در صورت شکست مرحله ابطال Setup Token پس از فعال‌شدن marker؛
- تأیید ورود واقعی Owner از `/auth/login`، نشست Laravel و مجوزهای Owner در تست MySQL؛
- جداسازی کامل تست‌های installer MySQL از اجرای SQLite.

### Documentation

- اضافه‌شدن چک‌لیست پذیرش دستی نصب برای cPanel و هاست اشتراکی در `docs/INSTALLER_MANUAL_ACCEPTANCE.md`.

## Unreleased — Phase 3.3 Secure Installation Completion — 2026-12-02

### Added

- فرم مرحله سوم نصاب برای تنظیمات عمومی سایت و نخستین Owner؛
- تولید اتمیک `.env` production با APP_KEY سازگار با Laravel و پشتیبانی از رمزهای خاص دیتابیس؛
- provisioning مستقل Owner، نقش‌ها، مجوزها، Settings و Module Registry پایه؛
- journal خصوصی recovery برای شکست فایل محیط، transaction مالک یا marker؛
- فعال‌سازی marker مستقل، ابطال Setup Token و صفحه موفقیت نصب.

### Security

- جلوگیری از بازنویسی `.env` یا تصاحب دیتابیس دارای User/Owner؛
- hash/bcrypt و عدم ثبت رمزها، APP_KEY خام یا Setup Token در state/journal/log؛
- ثبت رویداد امنیتی و Audit نصب بدون داده حساس؛
- revalidation Diagnostics، schema و SQL history پیش از ایجاد Owner.

### Tests

- نصب تازه MySQL و ایجاد دقیقاً یک Owner؛
- سازگاری APP_KEY و password hash با Laravel؛
- recovery شکست marker بدون ایجاد Owner تکراری یا تغییر رمز؛
- رد فایل `.env` موجود، Owner قبلی، ورودی نامعتبر و رمز دیتابیس دارای نویسه خاص؛
- flow کامل HTTP، قفل نصاب و ابطال Setup Token.

## Unreleased — Phase 3.2.1 SQL Runner Hardening — 2026-12-02

### Security Fixes

- الزام Diagnostics موفق و اجرای مجدد بررسی‌های critical پیش از اتصال و اجرای SQL؛
- رد نتیجه قابل‌ویرایش session یا فرم مرورگر به‌عنوان مجوز محیط؛
- تطبیق دقیق schema شامل type، nullable، default، کلیدها، Indexها، Foreign Key و Check Constraint؛
- رد جدول هم‌نام ناقص یا مغایر بدون حذف یا بازنویسی داده؛
- اعتبارسنجی status، checksum، نسخه ناشناس، ترتیب و رکوردهای ناقص History؛
- تبدیل `running` قطع‌شده به `recovery_required` و تفکیک شکست پیش از اجرا با `failed`.

### Tests

- recovery قطع‌شده نسخه‌های ۰۰۰۱، ۰۰۰۲ و ۰۰۰۳ با حفظ داده؛
- جدول ناقص، type/Index/Foreign Key اشتباه و دیتابیس foreign؛
- History ناشناس، ناقص و خارج از ترتیب؛
- اجرای دیتابیس بدون Diagnostics و شکست Diagnostics پس از موفقیت قبلی؛
- تست lock برای جلوگیری از اجرای هم‌زمان.

## Unreleased — Phase 3.2 Database Connection and SQL Runner — 2026-12-02

### Added

- اتصال مستقل PDO MySQL با اعتبارسنجی ورودی، `utf8mb4`، timeout و prepared statement واقعی؛
- preflight و طبقه‌بندی دیتابیس بدون حذف جدول یا داده؛
- کاتالوگ checksumدار SQL، تاریخچه `cms_schema_versions` و اجرای نسخه‌های ۰۰۰۱ تا ۰۰۰۵؛
- recovery کنترل‌شده برای اجرای ناقص DDL و بررسی postcondition؛
- قفل فایل و advisory lock MySQL؛
- فرم مرحله دوم نصاب برای test، preflight و اجرای صریح SQL؛
- تست‌های SQLite و MySQL برای نصب تازه، recovery، checksum، foreign database، lock و ورودی‌های نامعتبر.

### Security

- رمز دیتابیس در session، state، URL، log و repository ذخیره نمی‌شود؛
- خطاهای PDO و SQL به کدهای کنترل‌شده تبدیل می‌شوند؛
- دیتابیس foreign یا schema ناشناخته تصاحب نمی‌شود؛
- تست‌های MySQL فقط از دیتابیس‌های اختصاصی استفاده می‌کنند و `modular_cms_local` را لمس نمی‌کنند.

## Unreleased — Phase 3.1.1 Installer Security Hardening — 2026-12-02

### Security Fixes

- الزام POST و CSRF معتبر برای logout و حفظ نشست در درخواست نامعتبر؛
- اضافه‌شدن marker مستقل نصب خارج از public و بی‌اعتبار کردن `state.json` قابل ویرایش برای قفل‌کردن نصب آزمایشی؛
- مسدودسازی Setup Token قدیمی و عملیات نصاب پس از فعال شدن marker؛
- تقویت کنترل symlink برای state، session، token، lock و مسیرهای عمومی حساس؛
- حفظ استقلال نصاب از Laravel، vendor، `.env` و دیتابیس.

### Tests

- تست HTTP مستقل برای logout، CSRF، session fixation، expiration و rate limit؛
- تست marker نصب و بی‌اثر بودن state جعلی؛
- تست exposure و symlink در مسیرهای public/private؛
- تست نبود token خام در فایل‌های runtime.

## Unreleased — Phase 3.1 Independent Installer Bootstrap — 2026-12-02

### Added

- bootstrap مستقل نصاب، autoloader محدود و entry point عمومی در `public/installer/index.php`؛
- Setup Token هش‌شده، session محدود، CSRF، rate limit و installation lock؛
- state machine اولیه برای وضعیت Diagnostics؛
- بررسی مستقل PHP، extensionها، crypto، filesystem، document root، public exposure، limits و سازگاری هاست اشتراکی؛
- ابزار محلی تولید Setup Token و مستندات معماری، Diagnostics و امنیت نصاب؛
- تست‌های standalone بدون vendor و تست خطای extension در `php -n`.

### Security

- نگه‌داری state و credential hash خارج از public با ذخیره‌سازی اتمیک؛
- جلوگیری از اجرای Diagnostics هم‌زمان و محدودسازی تلاش‌های ورود؛
- اصلاح تشخیص public exposure برای اجازه دادن به entry point عمومی نصاب و رد PHP داخلی اضافی؛
- عدم اتصال دیتابیس، اجرای SQL، تغییر `APP_KEY` یا ساخت owner در این فاز.

### Tests

- تست browser برای ورود Setup Token، اجرای Diagnostics، نمایش نتیجه و خروج امن؛
- تست unit برای bootstrap مستقل، token، state و lock.

## Unreleased — Phase 2.4 Core Integration — 2026-12-02

### Added

- تکمیل Module Registry با manifest اعلانی، dependency، سازگاری نسخه، health و حفاظت از Core moduleها؛
- قراردادهای Media، Comments، Messages، Theme و Visitor Analytics بدون ساخت implementation یا جدول اجرایی؛
- استاندارد API، OpenAPI اولیه و مستندات آمادگی Installer؛
- migration و SQL افزایشی `0005_module_registry_contract.sql`.

### Security

- پاک‌سازی بازگشتی فرزندان عناصر HTML ناشناخته برای جلوگیری از عبور Stored XSS تو‌در‌تو؛
- جلوگیری از اجرای package، provider یا کد خارجی از طریق Module Registry؛
- محدودکردن context موتور قالب به داده عمومی و منتشرشده.

### Tests

- تست عدم غیرفعال‌سازی Core module، بررسی dependency و حفظ metadata؛
- تست Sanitizer برای containerهای ناشناخته و محتوای فعال تو‌در‌تو.

## Unreleased — Phase 2.3.1 Content Hardening — 2026-12-02

### Security Fixes

- حذف fallback ناامن HTML و رد کنترل‌شده ذخیره در نبود DOM/libxml یا شکست parser؛
- اعمال Resource Scope روی list، search و show محتوای Post/Page؛
- جلوگیری از نمایش URL slug draft و جلوگیری از تکرار public snapshot slug؛
- اضافه‌شدن ماتریس صریح workflow و حفظ انتشار مستقیم Agent دارای مجوز؛
- تولید شماره Revision با شمارنده قفل‌شده و migration نسخه 0004.

### Tests

- تست event handler، URL خطرناک، HTML نامعتبر، نبود DOM و شکست parser؛
- تست IDOR و list/search محدود به Resource Scope؛
- تست URL قدیمی/جدید، canonical، duplicate snapshot و ماتریس انتقال؛
- تست monotonic revision counter روی SQLite و MySQL.

## Unreleased — Phase 2.3 Content Management — 2026-12-02

### Added

- مدل‌های Post، Page، Category، Tag، revision و idempotency؛
- وضعیت‌های انتشار، snapshot عمومی، زمان‌بندی و فرمان `content:publish-scheduled`؛
- API نسخه‌دار مطالب، صفحات، taxonomy و revisionها؛
- sanitization بدنه HTML، optimistic locking، idempotency و مسیرهای public نمونه؛
- migration و SQL مستقل `0003_content_management.sql`؛
- تست‌های workflow، XSS، مجوز Agent، snapshot عمومی، زمان‌بندی، taxonomy و SQL parity؛
- مستندات CONTENT، workflow، API و revisions.

### Security

- کنترل مجوز در Service برای عملیات محتوا و انتشار؛
- جلوگیری از نمایش draft در public و حفظ snapshot منتشرشده هنگام ویرایش؛
- جلوگیری از XSS با allowlist و حذف URLهای ناامن؛
- ثبت عملیات محتوا و taxonomy در Audit Log.

### Deferred

- رسانه و گالری، نظرات و پیام‌ها، قالب، صفحه‌ساز، پنل نهایی، Installer و Updater.

## Unreleased — Phase 2.2 Core Infrastructure and Settings — 2026-12-02

### Added

- Settings Service مرکزی با namespace، type، default، validation، public/private visibility و cache invalidation؛
- encryption برای sensitive settings، جلوگیری از تغییر APP_KEY و تاریخچه hashشده تنظیمات؛
- API نسخه‌دار مشاهده و ویرایش تنظیمات با پشتیبانی Human/Agent و کنترل Service-level؛
- قراردادهای Site Configuration، Module Registry، Event Dispatching، Audit، Version و Health؛
- رجیستری اولیه ماژول‌ها و رویداد `SettingChanged`؛
- Migration و SQL مستقل `0002_core_settings_and_modules`؛
- صفحه وضعیت اولیه Modular CMS به‌جای صفحه پیش‌فرض Laravel؛
- تست‌های Settings، Core Services، Cache، Audit، API authorization، migration و SQL parity.

### Security Fixes

- جست‌وجوی Settings بر اساس کلید کامل namespaceدار و جلوگیری از ثبت key ناسازگار؛
- حذف hash مقدار از Audit، Security Event و history برای sensitive settings؛
- اضافه‌شدن تست عدم افشای تاریخچه حساس.

### Deferred

- مدیریت مطالب، صفحات، دسته‌بندی‌ها و revisionها به فاز ۲.۳؛
- موتور قالب و تنظیمات اختصاصی قالب به فاز ۶؛
- Installer، Updater، Backup و Recovery عملیاتی به فازهای مربوط.

## Unreleased — Phase 2.1.1 Security Hardening — 2026-12-01

### Added

- کنترل Service-level برای مالکیت و سقف مجوز ایجاد، revoke و rotate توکن؛
- اعتبارسنجی token abilities، resource scopes، allowed IP و محدودیت‌های عملیاتی؛
- چالش دومرحله‌ای دارای TTL، سقف تلاش و قفل موقت؛
- Middleware بررسی وضعیت فعال نشست‌های web و resource-aware permission checks؛
- تست‌های امنیتی برای IDOR، privilege escalation، token lifecycle، TOTP و نشست تعلیق‌شده.

### Changed

- عملیات حساس دسترسی، حساب و rotation توکن transaction و Audit Log دارند؛
- مستندات امنیت، احراز هویت، مجوزدهی و هویت با hardening جدید به‌روزرسانی شد.

## Unreleased — Local Development Setup — 2026-12-01

### Added

- راهنمای اجرای محلی در `docs/LOCAL_DEVELOPMENT.md`؛
- تنظیم مستندات برای اجرای پروژه روی `127.0.0.1:8000`، Migration، Build و تست‌ها؛
- ثبت نبودن Service Worker در مخزن و نکات جداسازی Origin محلی.

### Changed

- README برای مراحل راه‌اندازی محلی به‌روزرسانی شد؛
- `node_modules/` به‌عنوان وابستگی محلی به gitignore اضافه شد.

## Unreleased — Phase 2.1 — 2026-12-01

### Added

- مدل‌های Human/User و Agent با وضعیت، انقضا، مسئول و محدودیت عملیاتی؛
- مالک singleton و انتقال امن مالکیت؛
- role/permission registry، grant مستقیم allow/deny و deny precedence؛
- API token با hash، expiry، revoke، rotate، ability و resource scope؛
- ورود، خروج، Laravel password broker، نشست‌های قابل لغو و TOTP/recovery code؛
- security event و audit log با request id؛
- API نسخه‌دار هویت و مدیریت حداقلی user/agent/access/token؛
- migration و SQL نسخه‌دار identity با تست parity؛
- مستندات هویت، احراز هویت، مجوزدهی و Agent API.

### Deferred

- پنل گرافیکی کامل کاربران و نقش‌ها؛
- مدیریت محتوا، رسانه، قالب و آمار؛
- Installer/Updater/Recovery/Backup عملیاتی؛
- OpenAPI generator، MCP adapter و resource authorization در ماژول‌های آینده.

## Unreleased — CI Compatibility Fix — 2026-12-01

- Composer lock resolution is constrained to the declared PHP 8.3 minimum.
- GitHub Actions checkout uses actions/checkout@v5.

## Unreleased — Pre-Phase 2 Quality Baseline — 2026-12-01

### Added

- دستورالعمل دائمی توسعه در AGENTS.md؛
- GitHub Actions برای Composer validation، Composer security audit، Pint و PHPUnit روی PHP 8.3 و 8.4؛
- سیاست گسترده‌تر gitignore برای دیتابیس محلی، dump، backup، release archive و secret fileها.

## Unreleased — Phase 1 — 2026-12-01

### Added

- اسکلت مستقل Laravel برای Modular CMS؛
- مستندات محدوده، ممیزی مرجع، معماری، دیتابیس، installer/updater، theme و امنیت؛
- مرزهای اولیه installer، updater، recovery، backup و diagnostics؛
- gitignore و تنظیمات حذف secret، backup، media و release archive؛
- workflow اولیه GitHub Actions برای اعتبارسنجی Composer.

### Not implemented yet

- مدیریت واقعی محتوا، کاربران، رسانه، نظرات، پیام‌ها و آمار؛
- اجرای installer یا updater؛
- schema نهایی و migrationهای production؛
- قالب یا صفحه‌ساز؛
- انتشار release عملیاتی.
