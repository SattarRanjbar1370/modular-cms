<section class="content-workspace" data-content-panel data-api-base="{{ url('/admin/content') }}" data-csrf="{{ csrf_token() }}">
    <nav class="content-tabs" aria-label="مدیریت محتوا">
        @foreach ([['posts', 'مطالب', 'posts.view'], ['pages', 'صفحات', 'pages.view'], ['categories', 'دسته‌بندی‌ها', 'categories.view'], ['tags', 'برچسب‌ها', 'tags.view']] as [$key, $label, $permission])
            @if (in_array($permission, $permissions, true))
                <button class="content-tab" type="button" data-content-kind="{{ $key }}">{{ $label }}</button>
            @endif
        @endforeach
    </nav>
    <div class="content-toolbar">
        <div class="content-filters" data-content-filters>
            <label class="content-search"><span class="sr-only">جستجو</span><input type="search" data-content-search placeholder="جستجو در عنوان و متن…"></label>
            <select data-content-status aria-label="وضعیت"><option value="">همه وضعیت‌ها</option><option value="draft">پیش‌نویس</option><option value="pending_review">در انتظار بررسی</option><option value="approved">تأییدشده</option><option value="scheduled">زمان‌بندی‌شده</option><option value="published">منتشرشده</option><option value="archived">بایگانی</option></select>
            <select data-content-sort aria-label="مرتب‌سازی"><option value="created_at:desc">جدیدترین</option><option value="updated_at:desc">آخرین تغییر</option><option value="title:asc">عنوان الفبایی</option><option value="title:desc">عنوان معکوس</option></select>
            <select data-content-category-filter aria-label="دسته‌بندی"><option value="">همه دسته‌بندی‌ها</option></select>
            <select data-content-tag-filter aria-label="برچسب"><option value="">همه برچسب‌ها</option></select>
            <label class="content-trash-toggle"><input type="checkbox" data-content-trash> زباله‌دان</label>
        </div>
        <button class="primary-button" type="button" data-content-create>افزودن</button>
    </div>
    <div class="content-bulk" data-content-bulk hidden>
        <span data-content-selected>۰ مورد انتخاب شده</span>
        <select data-content-bulk-action aria-label="عملیات گروهی"><option value="">عملیات گروهی</option><option value="trash">انتقال به زباله‌دان</option><option value="restore">بازیابی</option><option value="publish">انتشار</option><option value="draft">پیش‌نویس</option><option value="delete_permanently">حذف دائمی</option></select>
        <button class="secondary-button" type="button" data-content-apply-bulk>اجرا</button>
    </div>
    <div class="content-results" data-content-results aria-live="polite"></div>
    <section class="content-editor-screen" data-content-editor-screen hidden aria-label="ویرایش محتوا">
        <form class="content-editor-form" data-content-form data-dirty-form data-prevent-duplicate>
            <header class="content-editor-header">
                <div class="content-editor-heading">
                    <button class="secondary-button" type="button" data-content-close>بازگشت به فهرست</button>
                    <div><span class="eyebrow" data-editor-eyebrow>مدیریت محتوا</span><h2 data-editor-title>مورد جدید</h2></div>
                </div>
                <div class="content-editor-actions">
                    <span class="editor-save-state" data-editor-save-state aria-live="polite">ذخیره‌نشده</span>
                    <button class="secondary-button" type="button" data-content-preview>پیش‌نمایش</button>
                    <button class="secondary-button" type="button" data-editor-publish hidden>انتشار</button>
                    <button class="primary-button" type="submit" data-editor-save>ذخیره</button>
                </div>
            </header>
            <nav class="content-editor-tabs" role="tablist" aria-label="بخش‌های ویرایشگر">
                <button class="content-editor-tab is-active" type="button" role="tab" aria-selected="true" data-editor-tab="content">محتوای اصلی</button>
                <button class="content-editor-tab" type="button" role="tab" aria-selected="false" data-editor-tab="details">جزئیات</button>
                <button class="content-editor-tab" type="button" role="tab" aria-selected="false" data-editor-tab="seo">سئو</button>
                <button class="content-editor-tab" type="button" role="tab" aria-selected="false" data-editor-tab="history">تاریخچه</button>
            </nav>
            <section class="content-editor-pane" data-editor-pane="content" role="tabpanel">
                <div class="editor-title-grid">
                    <label class="editor-field" data-content-field>عنوان<input name="title" maxlength="255" required autocomplete="off"></label>
                    <label class="editor-field" data-content-field>نامک<input name="slug" maxlength="190" dir="ltr" autocomplete="off"></label>
                </div>
                <div class="editor-richtext" data-editor-richtext>
                    <div class="editor-toolbar" data-editor-toolbar role="toolbar" aria-label="ابزارهای قالب‌بندی">
                        <div class="toolbar-main-group" aria-label="ابزارهای پرکاربرد">
                            <span class="toolbar-button-group" aria-label="تاریخچه ویرایش">
                                <button type="button" data-editor-command="undo" aria-label="واگرد" title="واگرد"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M9 14 4 9l5-5M4 9h9a7 7 0 0 1 7 7v3"/></svg></button>
                                <button type="button" data-editor-command="redo" aria-label="ازنو" title="ازنو"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m15 14 5-5-5-5m5 5h-9a7 7 0 0 0-7 7v3"/></svg></button>
                            </span>
                            <span class="toolbar-button-group" aria-label="قالب‌بندی متن">
                                <button type="button" class="toolbar-mark" data-editor-command="bold" aria-label="ضخیم" title="ضخیم"><strong>B</strong></button>
                                <button type="button" class="toolbar-mark" data-editor-command="italic" aria-label="خمیده" title="خمیده"><em>I</em></button>
                                <button type="button" class="toolbar-mark" data-editor-command="underline" aria-label="زیرخط" title="زیرخط"><u>U</u></button>
                            </span>
                            <span class="toolbar-button-group" aria-label="درج سریع">
                                <button type="button" data-editor-command="link" aria-label="افزودن پیوند" title="افزودن پیوند"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m10 13.5 3.5-3.5m-5.8 5.8-1.4 1.4a4 4 0 0 1-5.7-5.7l4-4a4 4 0 0 1 5.7 0m3.4 1.2 1.4-1.4a4 4 0 0 1 5.7 5.7l-4 4a4 4 0 0 1-5.7 0"/></svg></button>
                                <button type="button" data-editor-command="image" aria-label="انتخاب یا بارگذاری تصویر" title="انتخاب یا بارگذاری تصویر"><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8" cy="9" r="1.5"/><path d="m4 17 5-5 3 3 3-4 5 6"/></svg></button>
                                <button type="button" data-editor-command="gallery" aria-label="درج گالری تصاویر" title="درج گالری تصاویر"><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/></svg></button>
                                <button type="button" data-editor-command="bullet-list" aria-label="فهرست نشانه‌دار" title="فهرست نشانه‌دار"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1.25"/><circle cx="4" cy="12" r="1.25"/><circle cx="4" cy="18" r="1.25"/></svg></button>
                            </span>
                            <span class="toolbar-button-group" aria-label="چیدمان پاراگراف">
                                <button type="button" data-editor-command="ordered-list" aria-label="فهرست شماره‌دار" title="فهرست شماره‌دار"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 6h11M10 12h11M10 18h11M3.5 5h2v3m-2-2h2M3.5 12h2l-2 2h2M3.5 17h2v2h-2"/></svg></button>
                                <button type="button" data-editor-command="align-right" aria-label="تراز راست" title="تراز راست"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M8 9h12M4 13h16M8 17h12"/></svg></button>
                            </span>
                        </div>
                        <details class="editor-overflow-menu" open>
                            <summary aria-label="ابزارهای بیشتر" title="ابزارهای بیشتر"><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg><span>بیشتر</span></summary>
                            <div class="editor-overflow-tools">
                                <div class="toolbar-tool-group" aria-label="ساختار متن">
                                    <label class="toolbar-select" title="سبک متن">سبک<select data-editor-heading aria-label="سبک متن"><option value="paragraph">متن</option><option value="1">تیتر ۱</option><option value="2">تیتر ۲</option><option value="3">تیتر ۳</option><option value="4">تیتر ۴</option><option value="5">تیتر ۵</option><option value="6">تیتر ۶</option></select></label>
                                    <button type="button" data-editor-command="strike" aria-label="خط‌خورده" title="خط‌خورده"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 12h16M7 7a5 5 0 0 1 9-3M17 17a5 5 0 0 1-9 3"/></svg></button>
                                    <label class="toolbar-color" title="رنگ متن">رنگ<input type="color" data-editor-color value="#12363d" aria-label="رنگ متن"></label>
                                </div>
                                <div class="toolbar-tool-group" aria-label="چیدمان پاراگراف">
                                    <button type="button" data-editor-command="align-right" aria-label="تراز راست" title="تراز راست"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M8 9h12M4 13h16M8 17h12"/></svg></button>
                                    <button type="button" data-editor-command="align-center" aria-label="تراز وسط" title="تراز وسط"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M7 9h10M4 13h16M7 17h10"/></svg></button>
                                    <button type="button" data-editor-command="align-left" aria-label="تراز چپ" title="تراز چپ"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M4 9h12M4 13h16M4 17h12"/></svg></button>
                                    <button type="button" data-editor-command="align-justify" aria-label="تراز دوطرفه" title="تراز دوطرفه"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M4 9h16M4 13h16M4 17h16"/></svg></button>
                                    <button type="button" data-editor-command="ordered-list" aria-label="فهرست شماره‌دار" title="فهرست شماره‌دار"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 6h11M10 12h11M10 18h11M3.5 5h2v3m-2-2h2M3.5 12h2l-2 2h2M3.5 17h2v2h-2"/></svg></button>
                                </div>
                                <div class="toolbar-tool-group" aria-label="درج محتوا">
                                    <button type="button" data-editor-command="blockquote" aria-label="نقل‌قول" title="نقل‌قول"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 11H5a3 3 0 0 1 3-3m11 3h-5a3 3 0 0 1 3-3M5 11v5h5v-5m4 0v5h5v-5"/><path d="M5 19h14"/></svg></button>
                                    <button type="button" data-editor-command="code-block" aria-label="بلوک کد" title="بلوک کد"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m8 7-5 5 5 5m8-10 5 5-5 5m-3-13-2 16"/></svg></button>
                                    <button type="button" data-editor-command="unlink" aria-label="حذف پیوند" title="حذف پیوند"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 13.5a5 5 0 0 0 7.1 0l3-3a5 5 0 0 0-7.1-7.1l-1.7 1.7M14 10.5a5 5 0 0 0-7.1 0l-3 3A5 5 0 0 0 11 20.6l1.7-1.7M4 4l16 16"/></svg></button>
                                    <button type="button" data-editor-command="table" aria-label="افزودن جدول" title="افزودن جدول"><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 10h18M3 15h18M9 4v16M15 4v16"/></svg></button>
                                    <button type="button" data-editor-command="table-row" aria-label="افزودن ردیف جدول" title="افزودن ردیف"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M4 11h16M4 17h10M8 14v6m-3-3h6"/></svg></button>
                                    <button type="button" data-editor-command="table-column" aria-label="افزودن ستون جدول" title="افزودن ستون"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 4v16M11 4v16M17 4v10m-3-3h6m-3-3v6"/></svg></button>
                                    <button type="button" data-editor-command="table-delete" aria-label="حذف جدول" title="حذف جدول"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M6 9h12v10H6zM9 12l6 4m0-4-6 4"/></svg></button>
                                    <button type="button" data-editor-command="image" aria-label="افزودن تصویر" title="افزودن تصویر"><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8" cy="9" r="1.5"/><path d="m4 17 5-5 3 3 3-4 5 6"/></svg></button>
                                </div>
                                <div class="toolbar-tool-group" aria-label="جهت نوشتار">
                                    <button type="button" data-editor-command="direction-rtl" aria-label="راست‌به‌چپ" title="جهت راست‌به‌چپ"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 6h16M4 12h11m-5-5 5 5-5 5M4 18h16"/></svg></button>
                                    <button type="button" data-editor-command="direction-ltr" aria-label="چپ‌به‌راست" title="جهت چپ‌به‌راست"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M20 6H4m16 6H9m5-5-5 5 5 5m6 1H4"/></svg></button>
                                </div>
                            </div>
                        </details>
                    </div>
                    <div class="editor-body" data-tiptap-root dir="rtl" aria-label="متن مطلب"></div>
                    <textarea name="body" class="editor-body-value" tabindex="-1" aria-hidden="true"></textarea>
                    <footer class="editor-metrics"><span data-editor-word-count>۰ واژه</span><span data-editor-read-time>کمتر از یک دقیقه</span><label>جهت نوشتار<select data-editor-direction><option value="rtl">راست‌به‌چپ</option><option value="ltr">چپ‌به‌راست</option></select></label></footer>
                </div>
            </section>
            <section class="content-editor-pane" data-editor-pane="details" role="tabpanel" hidden>
                <div class="content-form-grid">
                    <label class="content-wide" data-content-field>خلاصه<textarea name="excerpt" maxlength="5000" rows="4"></textarea></label>
                    <input type="hidden" name="body_format" value="html">
                    <label data-content-field>وضعیت پس از ذخیره<select name="desired_status"><option value="draft">پیش‌نویس</option><option value="pending_review">ارسال برای بررسی</option><option value="approved">تأیید</option><option value="scheduled">زمان‌بندی</option><option value="published">انتشار</option></select></label>
                    <label data-scheduled-at>زمان انتشار<input name="scheduled_at" type="datetime-local"></label>
                    <label data-post-only>دسته‌بندی‌ها<select name="category_ids" multiple size="5"></select></label>
                    <label data-post-only>برچسب‌ها<select name="tag_ids" multiple size="5"></select></label>
                    <label data-page-only>صفحه والد<select name="parent_id"><option value="">بدون والد</option></select></label>
                    <label class="content-wide" data-content-field>تصویر شاخص<input name="featured_media_reference" type="text" maxlength="2048" dir="ltr" placeholder="انتخاب از کتابخانه رسانه"><button type="button" class="secondary-button editor-media-pick" data-editor-pick-media="featured">انتخاب تصویر</button></label>
                    <label class="content-wide" data-content-field>خلاصه تغییر<input name="change_summary" maxlength="1000"></label>
                    <label data-taxonomy-only hidden>عنوان<input name="name" maxlength="150"></label>
                    <label class="content-wide" data-taxonomy-only hidden>توضیحات<textarea name="description" rows="3"></textarea></label>
                    <input type="hidden" name="lock_version">
                </div>
            </section>
            <section class="content-editor-pane editor-seo-pane" data-editor-pane="seo" role="tabpanel" hidden>
                <div class="panel-heading"><div><span class="eyebrow">بهینه‌سازی برای موتورهای جست‌وجو</span><h3>تنظیمات سئو</h3></div></div>
                <div class="content-form-grid seo-form-grid">
                    <label data-seo-field>عنوان متا<input name="meta_title" maxlength="255" data-seo-title autocomplete="off"><small><span data-seo-title-count>۰</span> از ۲۵۵ نویسه</small></label>
                    <label data-seo-field>توضیحات متا<textarea name="meta_description" maxlength="320" rows="3" data-seo-description></textarea><small><span data-seo-description-count>۰</span> از ۳۲۰ نویسه</small></label>
                    <label data-seo-field>Canonical<input name="canonical_url" type="url" maxlength="2048" dir="ltr" placeholder="خالی = نشانی اصلی محتوا"></label>
                    <label data-seo-field>نمایش در موتور جست‌وجو<select name="meta_robots"><option value="">استفاده از پیش‌فرض سایت</option><option value="index,follow">Index و Follow</option><option value="index,nofollow">Index و NoFollow</option><option value="noindex,follow">NoIndex و Follow</option><option value="noindex,nofollow">NoIndex و NoFollow</option></select></label>
                    <label data-seo-field>عنوان Open Graph<input name="og_title" maxlength="255" autocomplete="off"></label>
                    <label data-seo-field>توضیحات Open Graph<textarea name="og_description" maxlength="320" rows="3"></textarea></label>
                    <label class="content-wide" data-seo-field>نشانی تصویر اشتراک‌گذاری<input name="og_image_url" type="url" maxlength="2048" dir="ltr" placeholder="https://…"><button type="button" class="secondary-button editor-media-pick" data-editor-pick-media="og">انتخاب از کتابخانه رسانه</button></label>
                    <section class="seo-search-preview content-wide" aria-live="polite" aria-label="پیش‌نمایش تقریبی نتیجه جست‌وجو">
                        <span>پیش‌نمایش تقریبی نتیجه جست‌وجو</span>
                        <strong data-seo-preview-title>عنوان محتوا</strong>
                        <small dir="ltr" data-seo-preview-url></small>
                        <p data-seo-preview-description>توضیحات محتوا در نتیجه جست‌وجو نمایش داده می‌شود.</p>
                    </section>
                </div>
            </section>
            <section class="content-editor-pane" data-editor-pane="history" role="tabpanel" hidden>
                <div class="editor-history-list" data-editor-history-list><p>نسخه‌های ذخیره‌شده پس از انتخاب یک مورد نمایش داده می‌شوند.</p></div>
            </section>
        </form>
    </section>
    <dialog class="content-dialog" data-content-history>
        <div class="content-history"><div class="panel-heading"><div><span class="eyebrow">تاریخچه</span><h2>نسخه‌های محتوا</h2></div><button class="icon-button" type="button" data-history-close aria-label="بستن">×</button></div><div data-history-body></div></div>
    </dialog>
    <dialog class="content-dialog" data-editor-assets-dialog>
        <div class="content-history">
            <div class="panel-heading"><div><span class="eyebrow">کتابخانه رسانه</span><h2 data-asset-dialog-title>انتخاب تصویر</h2></div><button class="icon-button" type="button" data-asset-dialog-close aria-label="بستن">×</button></div>
            <label class="editor-upload-control"><span>بارگذاری تصویر از دستگاه</span><span class="file-select-control"><span>انتخاب تصویر</span><input type="file" accept="image/jpeg,image/png,image/gif,image/webp" data-editor-image-upload aria-label="انتخاب تصویر"></span></label>
            <div class="editor-asset-picker" data-editor-asset-picker aria-live="polite"></div>
            <label data-editor-gallery-mode hidden>نحوه نمایش<select data-editor-gallery-display><option value="grid">شبکه‌ای</option><option value="slider">اسلایدی</option></select></label>
            <button type="button" class="primary-button" data-editor-gallery-create hidden>ساخت گالری از تصاویر انتخاب‌شده</button>
        </div>
    </dialog>
    <dialog class="content-dialog" data-content-preview-dialog>
        <div class="content-history"><div class="panel-heading"><h2>پیش‌نمایش متن</h2><button class="icon-button" type="button" data-preview-close aria-label="بستن">×</button></div><article class="content-preview-text" data-preview-text></article></div>
    </dialog>
</section>
