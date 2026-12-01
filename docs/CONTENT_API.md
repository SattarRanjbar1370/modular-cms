# API مدیریت محتوا

API نسخه‌دار در `/api/v1` و با API Token احراز هویت می‌شود. همه کنترل‌های اصلی در Service انجام می‌شوند و middleware صرفاً احراز هویت و محدودیت نرخ را فراهم می‌کند.

## منابع

- `GET|POST /posts`
- `GET|PUT|DELETE /posts/{post}`
- `POST /posts/{post}/transition`
- `POST /posts/{post}/restore` و `DELETE /posts/{post}/force`
- `GET /posts/{post}/revisions` و `POST /posts/{post}/revisions/{revision}/restore`
- مسیرهای متناظر `/pages`
- `GET|POST|PUT|DELETE /categories` و restore
- `GET|POST|PUT|DELETE /tags` و restore

## Idempotency

در عملیات تغییر وضعیت یا ایجاد/ویرایش، ارسال `Idempotency-Key` اختیاری است. کلید به actor و operation محدود است؛ تکرار همان بدنه پاسخ ذخیره‌شده را با header `Idempotency-Replayed: true` برمی‌گرداند. استفاده از همان کلید برای بدنه متفاوت، `409` است.

## مجوزها

مجوزهای مستقل برای مشاهده draft، ایجاد، ویرایش خود/دیگران، ویرایش محتوای منتشرشده، review، approve، publish، schedule، حذف، بازیابی و revisionها در `PermissionCatalog` ثبت شده‌اند. عامل‌ها نمی‌توانند با token سقف مجوز حساب خود را افزایش دهند.

فهرست و جست‌وجو ابتدا مجوزهای `view` و `view-drafts` را جداگانه بررسی می‌کند و سپس Resource Scope همان token را روی شناسه منبع اعمال می‌کند. token محدود به یک Post نمی‌تواند Post دیگر را از list، search یا show مشاهده کند.

## نمونه ایجاد

```json
{
  "title": "عنوان مطلب",
  "body": "<p>بدنه امن‌شده</p>",
  "body_format": "html",
  "category_ids": [],
  "tag_ids": []
}
```

مسیر عمومی سایت برای نمونه اولیه `/posts/{slug}` و `/pages/{slug}` است و جایگزین قالب نهایی نیست.
