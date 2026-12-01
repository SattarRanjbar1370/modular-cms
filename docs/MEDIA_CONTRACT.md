# قرارداد رسانه و گالری

قرارداد `App\Contracts\Modules\MediaManager` مرز اتصال آینده رسانه است و در این مرحله implementation، جدول، upload endpoint یا UI ندارد.

هر رسانه باید شناسه مستقل، مالک، مسیر storage، MIME/type، اندازه، checksum، ابعاد تصویر، متن جایگزین، visibility (`public`/`private`)، دسته‌بندی و زمان ایجاد را نگه‌داری کند. مسیر storage نباید به release هسته وابسته باشد و باید زیر `cms-data` یا storage خارج از archive هسته قرار گیرد.

`authorize` برای Human و Agent باید permission و مالکیت/Resource Scope را در Service کنترل کند. `usages` محل استفاده در post، page، theme یا module را برمی‌گرداند و `canDelete` باید حذف رسانه در حال استفاده را رد کند. این قرارداد برای backup و updater آینده شناسه و metadata پایدار فراهم می‌کند.
