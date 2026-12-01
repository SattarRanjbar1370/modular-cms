# Agent API

## قرارداد

API از مسیر /api/v1 شروع می‌شود و با Authorization: Bearer mc_<token> احراز هویت می‌کند. Agent مستقل از browser session است. هر request یک X-Request-Id دارد که در security event و audit log ذخیره می‌شود.

## endpointهای فاز ۲.۱

| روش | مسیر | کاربرد |
| --- | --- | --- |
| GET | /api/v1/identity/me | هویت، token id و effective permissions |
| POST | /api/v1/users | ایجاد انسان با permission لازم |
| POST | /api/v1/users/{id}/suspend | تعلیق انسان |
| POST | /api/v1/agents | ایجاد Agent |
| POST | /api/v1/agents/{id}/suspend | قطع فوری Agent و tokenها |
| POST | /api/v1/tokens | ایجاد token با abilities محدود |
| POST | /api/v1/tokens/{id}/revoke | لغو token |
| POST | /api/v1/tokens/{id}/rotate | چرخش token |
| POST | /api/v1/access/roles | واگذاری role |
| POST | /api/v1/access/permissions | grant/deny مستقیم |

ایجاد token مقدار خام را فقط یک بار در پاسخ ایجاد/rotate برمی‌گرداند. هیچ endpoint مشاهده token خام یا hash وجود ندارد.

## مرزهای امنیتی

توانایی token هرگز از effective permissions حساب بیشتر نیست. Agent نمی‌تواند owner-only permission بگیرد، PHP یا command سیستم اجرا کند، یا به فایل‌های حساس دسترسی مستقیم داشته باشد. عملیات محتوا، تأیید انسانی، idempotency key و MCP در فازهای بعدی تکمیل می‌شوند.

OpenAPI و adapter آینده MCP باید از همین route contract و PermissionCatalog تولید شوند؛ در این فاز فایل تولیدکننده اضافه نشده است.
