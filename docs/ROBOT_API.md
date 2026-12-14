# راهنمای اتصال ربات‌ها

پایه API: `https://<site>/api/v1` (در محیط محلی: `http://127.0.0.1:8001/api/v1`).

احراز هویت با هدر زیر انجام می‌شود و توکن نباید در query string یا URL قرار گیرد:

```http
Authorization: Bearer <token>
Accept: application/json
```

برای صدور توکن از مسیر موجود مدیریت هویت استفاده کنید: `POST /api/v1/tokens`. توکن فقط در پاسخ ایجاد نمایش داده می‌شود. برای دیدگاه و پیام، مجوزهای حداقلی `comments.view/create/update/approve` و `messages.view/update/create` را جداگانه صادر کنید و در صورت نیاز Resource Scope محدود بگذارید.

مسیرهای ماژول جامعه:

- `GET /comments`، `POST /comments`، `POST /comments/{id}/reply` و `POST /comments/{id}/moderate`؛
- `GET /messages`، `POST /messages`، `POST /messages/{id}/read`، `archive`، `reply` و `assign`.

تمام خطاها JSON هستند. پاسخ داخلی پیام با `delivery_status=internal` به معنی ارسال ایمیل نیست؛ ارسال فقط پس از پیکربندی معتبر mail مجاز است.
