# رجیستری مجوزها و نقش‌ها

رجیستری canonical در app/Support/PermissionCatalog.php قرار دارد و IdentitySeeder آن را idempotent در دیتابیس ثبت می‌کند. مجوزهای دامنه‌های آینده فقط قرارداد هستند و فعال بودن آن‌ها به معنی پیاده‌سازی ماژول نیست.

دامنه‌ها: users، agents، roles، permissions، tokens، sessions، posts، pages، categories، media، gallery، comments، messages، themes، menus، settings، analytics، audit، backup، recovery، updates، diagnostics و system.

برای محتوا، view، view-drafts، create، update-own/update-others، update-published، submit-review، approve، publish، schedule، unpublish، delete، restore و revisionها مستقل هستند. SEO و homepage نیز مجوز جدا دارند.

## الگوی نقش‌های پیش‌فرض

| نقش | نوع | الگوی دسترسی |
| --- | --- | --- |
| Owner | human | فقط الگوی مرجع؛ جایگاه واقعی از site_owners |
| Administrator | human | مدیریت user/agent/role/permission/token/session و audit |
| Manager | human | مشاهده و مدیریت محدود user/agent و session |
| Editor | human | ایجاد، ویرایش خود و submit review |
| Author | human | ایجاد، ویرایش خود و submit review |
| Viewer | human | مشاهده محتوا و analytics |
| Agent Administrator | agent | مدیریت محدود agent و token |
| Agent Site Manager | agent | مدیریت محتوای موجود و taxonomy طبق الگوهای ثبت‌شده |
| Agent Content Manager | agent | ایجاد، ویرایش خود و submit review |
| Agent Content Publisher | agent | approve، publish، schedule و unpublish |
| Agent Content Creator | agent | ایجاد، ویرایش خود و submit review |
| Agent Observer | agent | مشاهده محتوا، analytics و diagnostics |

roleهای system حذف یا به role مالک تبدیل نمی‌شوند؛ role سفارشی با is_system = false قابل ایجاد است.
