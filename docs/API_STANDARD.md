# استاندارد API

## قرارداد پایه

مسیر فعلی `/api/v1` است و احراز هویت با API Token انجام می‌شود. هر پاسخ API باید header `X-Request-Id` داشته باشد. پاسخ فهرست‌ها از `data` و `meta` شامل اطلاعات صفحه‌بندی استفاده می‌کند:

```json
{
  "data": [],
  "meta": {"current_page": 1, "last_page": 1, "per_page": 20, "total": 0}
}
```

خطاها با HTTP status مناسب و ساختار Laravel شامل `message` و در خطاهای validation شامل `errors` برگردانده می‌شوند. خطاهای احراز هویت 401، مجوز 403، نبود منبع 404، تعارض idempotency/locking برابر 409 و ورودی نامعتبر 422 هستند.

## کنترل‌های مشترک

- permission در middleware و دوباره در Service بررسی می‌شود؛
- Agent و Human از یک authorization engine استفاده می‌کنند؛
- token abilities، Resource Scope، IP و تاریخ انقضا در هر درخواست مؤثرند؛
- نرخ درخواست با `throttle:api` و محدودیت عملیاتی کنترل می‌شود؛
- عملیات تغییر محتوا از `Idempotency-Key` پشتیبانی می‌کنند؛
- pagination و فیلترهای Search قبل از تولید پاسخ روی داده مجاز اعمال می‌شوند؛
- request ID فقط شناسه correlation است و اطلاعات حساس در آن وجود ندارد.

## سازگاری

ساختارهای فعلی `data`/`meta` محتوای اصلی با این قرارداد سازگارند. پاسخ‌های قدیمی هویت، توکن و Settings برای جلوگیری از تغییر ناسازگار، کلیدهای فعلی خود (`token`، `setting` و مانند آن) را حفظ می‌کنند؛ endpoint جدید یا نسخه بعدی باید از envelope استاندارد استفاده کند. تعریف OpenAPI فعلی در `docs/openapi.yaml` نگه‌داری می‌شود.
