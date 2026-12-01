# رجیستری مجوزها و نقش‌ها

رجیستری canonical در app/Support/PermissionCatalog.php قرار دارد و IdentitySeeder آن را idempotent در دیتابیس ثبت می‌کند. مجوزهای دامنه‌های آینده فقط قرارداد هستند و فعال بودن آن‌ها به معنی پیاده‌سازی ماژول نیست.

دامنه‌ها: users، agents، roles، permissions، tokens، sessions، posts، pages، categories، media، gallery، comments، messages، themes، menus، settings، analytics، audit، backup، recovery، updates، diagnostics و system.

برای محتوا، view، create، update، delete، publish و approve مستقل هستند.

## الگوی نقش‌های پیش‌فرض

| نقش | نوع | الگوی دسترسی |
| --- | --- | --- |
| Owner | human | فقط الگوی مرجع؛ جایگاه واقعی از site_owners |
| Administrator | human | مدیریت user/agent/role/permission/token/session و audit |
| Manager | human | مشاهده و مدیریت محدود user/agent و session |
| Editor | human | ایجاد و ویرایش و انتشار محتوای آینده |
| Author | human | ایجاد و ویرایش محتوای آینده؛ scope نهایی بعداً |
| Viewer | human | مشاهده محتوا و analytics |
| Agent Administrator | agent | مدیریت محدود agent و token |
| Agent Site Manager | agent | عملیات محتوای آینده |
| Agent Content Manager | agent | ایجاد و ویرایش محتوای آینده |
| Agent Content Publisher | agent | انتشار و تأیید محتوای آینده |
| Agent Content Creator | agent | ایجاد و ویرایش محتوای آینده |
| Agent Observer | agent | مشاهده محتوا، analytics و diagnostics |

roleهای system حذف یا به role مالک تبدیل نمی‌شوند؛ role سفارشی با is_system = false قابل ایجاد است.
