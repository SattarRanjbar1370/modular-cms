# مجوزدهی

## اصل تصمیم

مجوزها deny-by-default هستند. AuthorizationService وضعیت حساب، زمان اعتبار، roleها، grant مستقیم، deny صریح، توانایی token و resource scope را در سمت سرور بررسی می‌کند. Middleware برای route، Policyهای User/Agent و Gate برای بررسی استاندارد Laravel به همین سرویس متصل هستند.

ترتیب مؤثر:

1. حساب inactive/expired همیشه رد می‌شود.
2. مجوز owner-only برای غیرمالک رد می‌شود.
3. deny صریح بر allow نقش یا grant دیگر غلبه می‌کند.
4. token فقط می‌تواند مجموعه مجوز مؤثر حساب را محدودتر کند.
5. اگر token resource scope داشته باشد، هر عملیات باید resource منطبق داشته باشد.

## جلوگیری از privilege escalation

واگذاری role و permission نیازمند roles.assign یا permissions.assign است. غیرمالک فقط مجوزهایی را می‌تواند grant کند که خودش دارد؛ role دارای permission خارج از سقف عامل قابل واگذاری نیست. system.manage-owner و system.transfer-ownership قابل واگذاری نیستند.

در hardening مرحله ۲.۱.۱، کنترل مدیریت حساب و token در Service نیز اجباری است. مشاهده حساب به‌تنهایی برای ایجاد، revoke یا rotate توکن حساب دیگر کافی نیست؛ صادرکننده باید مجوز مدیریت همان User/Agent را نیز داشته باشد. Service از تغییر نقش یا permission مالک، تغییر دسترسی خود حساب و مدیریت حسابی با سقف بالاتر جلوگیری می‌کند.

Middleware مجوز مسیر را با resource مدل route ارزیابی می‌کند؛ بنابراین token دارای scope فقط روی resource منطبق قابل استفاده است و Policyهای User/Agent نیز همین resource binding را رعایت می‌کنند.

## تغییر فوری

مجوز در هر request از دیتابیس محاسبه می‌شود و در token snapshot نمی‌شود؛ بنابراین suspend، revoke یا تغییر role بدون صدور token جدید اعمال می‌شود.

## محدوده منابع

resource_scopes روی token شامل نوع resource، شناسه اختیاری، permissionها و پنجره زمانی است. اعمال کامل این scope روی ماژول‌های محتوا به فازهای بعدی موکول است، اما قرارداد آن از فاز ۲.۱ برقرار است.

تغییرات حساس نقش و permission داخل transaction انجام و در Audit Log ثبت می‌شوند؛ deny صریح همچنان بر تمام allowها اولویت دارد.
