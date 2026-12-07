# الزامات امنیتی

## هویت و دسترسی فاز ۲.۱

- password فقط با Laravel Hash و minimum length مسیرهای مدیریتی ذخیره می‌شود؛
- session guard استاندارد، session regeneration و CSRF مسیرهای web را محافظت می‌کند؛
- TOTP secret encrypted و recovery code hash‌شده است؛
- token خام، password و secret وارد audit/security metadata نمی‌شوند؛
- API token فقط با hash جست‌وجو می‌شود و revoke/expiry/status در هر request بررسی می‌شود؛
- login/API/operation rate limit فعال است؛
- status، expiry، owner-only و deny precedence در سمت سرور اعمال می‌شوند؛
- تغییر role و permission audit می‌شود و تاریخچه امنیتی توسط actor عادی قابل تغییر نیست؛
- هر request شناسه UUID و هر event actor، IP و user agent قابل ثبت دارد؛
- تعلیق user/agent دسترسی عملیاتی و tokenهای آن را قطع می‌کند.

## Hardening مرحله ۲.۱.۱

- ایجاد token برای حساب دیگر علاوه بر `tokens.create` به مجوز مدیریت همان نوع حساب نیاز دارد؛ `users.view` یا `agents.view` به‌تنهایی کافی نیست؛
- abilities توکن باید هم در سقف حساب هدف و هم در سقف صادرکننده باشد؛ wildcard فقط برای صدور مالک به مالک مجاز است؛
- revoke و rotate در Service مالکیت یا مجوز مدیریت هدف را بررسی می‌کنند، به‌صورت transaction اجرا می‌شوند و در Audit Log ثبت می‌شوند؛ rotation تاریخ انقضا، scope، IP و محدودیت‌های عملیاتی را حفظ می‌کند؛
- اعتبارسنجی scope، IP، تاریخ و محدودیت‌های token در Service انجام می‌شود و scope مسیرهای دارای مدل را نیز محدود می‌کند؛
- نشست web حساب inactive، suspended یا expired در درخواست بعدی رد و invalidate می‌شود؛
- چالش دومرحله‌ای پنج دقیقه اعتبار، حداکثر پنج تلاش و پس از آن قفل موقت دارد؛ ورود مجدد با password شمارنده را reset نمی‌کند؛
- غیرفعال‌سازی TOTP علاوه بر احراز مجدد password به TOTP یا Recovery Code معتبر نیاز دارد؛
- metadata رویدادها به‌صورت بازگشتی کلیدهای حساس را حذف می‌کند و token خام، کد و secret در Log ذخیره نمی‌شوند.

## Settings و Core فاز ۲.۲

- Settings API برای مشاهده و ویرایش به `settings.view` و `settings.update` نیاز دارد و مجوز در Service نیز دوباره بررسی می‌شود؛
- Agentها فقط در محدوده permission خود به تنظیمات public دسترسی دارند؛ private settings فقط برای owner است؛
- تنظیمات sensitive با encryption ذخیره و در API، Audit، Security Event و history به‌صورت خام نمایش یا ذخیره نمی‌شوند؛ برای آن‌ها حتی hash مقدار نیز ثبت نمی‌شود و فقط وقوع تغییر باقی می‌ماند؛
- `APP_KEY` و کلیدهای زیرساختی از مسیر عمومی Settings قابل تغییر نیستند؛
- تاریخچه تنظیمات فقط hash مقدار و metadata غیرحساس نگه می‌دارد؛
- Cache پس از تغییر تنظیم invalidate می‌شود تا مقدار قدیمی در مصرف عمومی باقی نماند.

## مدیریت محتوا فاز ۲.۳

- کنترل مجوز محتوا در `ContentService` و برای actorهای User و Agent انجام می‌شود؛ token فقط توانایی‌های ثبت‌شده و سقف حساب را مصرف می‌کند؛
- ویرایش محتوای منتشرشده به `update-published` نیاز دارد و snapshot public تا انتشار صریح نسخه جدید حفظ می‌شود؛
- بدنه HTML با allowlist تگ/attribute، حذف event handler و بررسی schemeهای URL پاک‌سازی می‌شود؛ خروجی view عمومی فقط بدنه sanitize‌شده را با escaping مناسب عنوان‌ها نمایش می‌دهد؛
- `lock_version` و قفل تراکنشی از overwrite ناخواسته جلوگیری می‌کنند؛ `409` باید با reload و تصمیم کاربر مدیریت شود؛
- restore revision یکتایی slug را بررسی می‌کند و وضعیت را برای review مجدد می‌گذارد؛
- Idempotency به actor، operation و کلید درخواست محدود است و reuse با payload متفاوت رد می‌شود؛
- عملیات محتوایی، taxonomy و publication در Audit Log ثبت می‌شوند.

## SEO فاز ۵.۳.۳

- ویرایش فیلدهای SEO محتوا و taxonomy به مجوزهای جداگانه `*.seo-update` نیاز دارد و در Service نیز کنترل می‌شود؛
- Canonical و تصویر Open Graph فقط URLهای HTTP(S) معتبر یا مسیر محلی مجاز تصویر را می‌پذیرند؛ داده‌ها در HTML attribute با escaping قالب و در JSON-LD با HEX escaping درج می‌شوند؛
- sitemap فقط snapshot منتشرشده و قابل ایندکس را می‌خواند، canonical خارجی را حذف می‌کند و XML را escape می‌کند؛
- robots.txt فقط متن ساده است و نویسه‌های کنترلی حذف می‌شوند؛
- تغییر slug منتشرشده تا انتشار نسخه جدید مسیر قبلی را حفظ می‌کند؛ پس از انتشار redirectهای 301 به slug منتشرشده مقصد مستقیم می‌روند، زنجیره‌ها تخت می‌شوند و مقصد نامعتبر یا unpublished ریدایرکت نمی‌شود.

## تثبیت فاز ۲.۳.۱

- اگر `DOMDocument` و `libxml` در دسترس نباشند یا parser شکست بخورد، ذخیره HTML با خطای کنترل‌شده رد می‌شود؛ هیچ fallback مبتنی بر `strip_tags` استفاده نمی‌شود؛
- CI و راهنمای توسعه وجود extensionهای `dom` و `libxml` را بررسی می‌کنند؛
- list و search با permissionهای `view`/`view-drafts` و Resource Scope همان token فیلتر می‌شوند؛ show نیز resource type درست (`post` یا `page`) را به authorization می‌دهد؛
- public فقط slug موجود در `published_snapshot` را می‌پذیرد؛ slug نسخه draft جدید پیش از انتشار 404 است. از فاز ۵.۳.۳، پس از انتشار slug جدید، slug قبلی به‌صورت 301 مستقیم هدایت می‌شود.
- ماتریس انتقال وضعیت پیش از بررسی permission مقصد اعمال می‌شود و انتقال‌های خارج از workflow رد می‌شوند؛
- شماره revision از شمارنده قفل‌شده رکورد محتوا تولید می‌شود و هم migration و هم unique constraint از نسخه تکراری جلوگیری می‌کنند.

## مالک

فقط یک User فعال می‌تواند owner باشد. حذف/تعلیق owner و ایجاد owner دوم رد می‌شود. انتقال نیازمند owner فعلی و احراز مجدد است و در transaction ثبت می‌شود.

## انتشار

پیش از release باید secret scan، Composer audit، license review و بررسی manifest/signature انجام شود. پروژه مرجع، .env، backup، dump و کلیدها وارد repository جدید نمی‌شوند.

## محدودیت فاز

Password reset از broker Laravel استفاده می‌کند، اما notification و تجربه کامل پنل در فازهای بعد تکمیل می‌شود. رسانه در ۵.۴.۱ روی دیسک private نگه‌داری می‌شود؛ نوع فایل با Fileinfo تعیین، تصاویر با GD پردازش، فایل عمومی فقط از route محدود و با nosniff ارائه، فایل خصوصی با مجوز و Resource Scope کنترل، و حذف رسانه‌های دارای ارجاع رد می‌شود. نصاب، updater و backup/recovery عملیاتی در مراحل مربوط به خود تکمیل می‌شوند.

## یکپارچه‌سازی هسته فاز ۲.۴

- Module Registry فقط manifest اعلانی ذخیره می‌کند و service provider، package یا کد ناشناس را اجرا نمی‌کند؛
- ماژول‌های Core قابل غیرفعال‌سازی نیستند و dependency، حداقل نسخه هسته و وابستگی ماژول‌های فعال پیش از تغییر وضعیت بررسی می‌شود؛
- غیرفعال‌سازی ماژول اختیاری داده یا محتوای آن را حذف نمی‌کند؛
- عناصر HTML ناشناخته پیش از unwrap شدن به‌صورت بازگشتی پاک‌سازی می‌شوند تا script یا event handler تو‌در‌تو از traversal عبور نکند؛
- قرارداد Theme فقط داده عمومی و منتشرشده را مصرف می‌کند و قراردادهای Media، Comments، Messages و Analytics تا زمان implementation دارای side effect نیستند؛
- سیاست slug قدیمی در این فاز همچنان 404 است و redirect 301 فقط در Roadmap باقی می‌ماند.

## نصاب مستقل فاز ۳.۱

- نصاب مستقل به Laravel، Composer، Node.js، Artisan یا دیتابیس وابسته نیست؛
- فقط entry point عمومی در `public/installer/index.php` مجاز است و سورس داخلی، state، session، lock و Setup Token hash خارج از public قرار می‌گیرند؛
- Setup Token خام ذخیره یا log نمی‌شود و login با CSRF، rate limit، نشست محدود و regenerate محافظت می‌شود؛
- Diagnostics با lock اتمیک اجرا می‌شود و هم‌زمانی عملیات را رد می‌کند؛
- پاسخ‌های نصاب headerهای امنیتی و escape خروجی دارند؛
- در نبود جداسازی public/private یا وجود فایل PHP داخلی در مسیر عمومی، بررسی بحرانی شکست می‌خورد؛
- فاز ۳.۱ فقط Diagnostics و نشست نصاب را فراهم می‌کند؛ اتصال و SQL در ۳.۲ و provisioning مالک/APP_KEY در ۳.۳ در Control Plane مستقل انجام می‌شوند.

## سخت‌سازی فاز ۳.۱.۱

- logout فقط با POST و CSRF معتبر اجرا می‌شود و درخواست نامعتبر نشست احراز‌شده را destroy نمی‌کند؛
- session expiration، session fixation و rate limit تلاش‌های ناموفق با تست مستقل HTTP پوشش داده شده‌اند؛
- نصب واقعی با marker مستقل و خارج از public تشخیص داده می‌شود؛ مقدار قابل ویرایش `state.json` به‌تنهایی نمی‌تواند نصاب آزمایشی را قفل کند؛
- پس از فعال شدن marker، Setup Token قدیمی و routeهای عملیاتی نصاب رد می‌شوند؛ marker فقط پس از تکمیل موفق نصب فاز ۳.۳ فعال می‌شود؛
- Path Guard، token، lock و session مسیرهای symlink را رد می‌کنند و Diagnostics symlinkهای مسیر عمومی حساس را failure گزارش می‌دهد؛
- تست‌ها نبود vendor، نبود `.env`، نبود اتصال دیتابیس و ذخیره نشدن token خام را بررسی می‌کنند.


## ویرایشگر محتوای پنل — فاز ۵.۳.۲

- Tiptap و افزونه‌هایش در bundle محلی قرار دارند، notice مجوز MIT همراه bundle است و runtime درخواست CDN یا سرویس خارجی ندارد.
- محتوای HTML فقط پس از عبور از `ContentSanitizer` سمت سرور ذخیره می‌شود؛ preview ویرایش‌نشده به‌صورت متن نمایش داده می‌شود و به DOM خام inject نمی‌شود.
- Sanitizer اجازه CSS عمومی نمی‌دهد؛ تنها رنگ هگز، تراز چهارحالته و `dir` با مقادیر محدود را حفظ می‌کند. URLهای `href` و `src` همچنان با allowlist طرح بررسی می‌شوند و Base64 تصویر در Tiptap غیرفعال است.
- ذخیره خودکار تنها برای draftهای تغییرکرده انجام می‌شود و قفل تک‌درخواستی مانع overlap است؛ خطاها پایدار اعلام می‌شوند و محتوای محلی تا اقدام کاربر باقی می‌ماند.
- انتخابگر رسانه و metadataهای SEO خارج از فاز ۵.۳.۲ هستند.
