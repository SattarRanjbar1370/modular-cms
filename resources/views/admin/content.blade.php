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
                    <button class="secondary-button" type="button" data-content-preview>پیش‌نمایش متن</button>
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
                        <label class="toolbar-select">سبک<select data-editor-heading aria-label="سبک متن"><option value="paragraph">متن</option><option value="1">تیتر ۱</option><option value="2">تیتر ۲</option><option value="3">تیتر ۳</option><option value="4">تیتر ۴</option><option value="5">تیتر ۵</option><option value="6">تیتر ۶</option></select></label>
                        <button type="button" data-editor-command="bold" aria-label="ضخیم" title="ضخیم"><strong>ض</strong></button>
                        <button type="button" data-editor-command="italic" aria-label="خمیده" title="خمیده"><em>خ</em></button>
                        <button type="button" data-editor-command="underline" aria-label="زیرخط" title="زیرخط"><u>ز</u></button>
                        <button type="button" data-editor-command="strike" aria-label="خط‌خورده" title="خط‌خورده"><s>خ</s></button>
                        <label class="toolbar-color" title="رنگ متن">رنگ<input type="color" data-editor-color value="#12363d" aria-label="رنگ متن"></label>
                        <button type="button" data-editor-command="align-right" aria-label="تراز راست" title="تراز راست">راست</button>
                        <button type="button" data-editor-command="align-center" aria-label="تراز وسط" title="تراز وسط">وسط</button>
                        <button type="button" data-editor-command="align-left" aria-label="تراز چپ" title="تراز چپ">چپ</button>
                        <button type="button" data-editor-command="align-justify" aria-label="تراز دوطرفه" title="تراز دوطرفه">دوطرفه</button>
                        <button type="button" data-editor-command="bullet-list" aria-label="فهرست نشانه‌دار" title="فهرست نشانه‌دار">• فهرست</button>
                        <button type="button" data-editor-command="ordered-list" aria-label="فهرست شماره‌دار" title="فهرست شماره‌دار">۱. فهرست</button>
                        <button type="button" data-editor-command="blockquote" aria-label="نقل‌قول" title="نقل‌قول">نقل‌قول</button>
                        <button type="button" data-editor-command="code-block" aria-label="بلوک کد" title="بلوک کد">کد</button>
                        <button type="button" data-editor-command="link" aria-label="پیوند" title="افزودن پیوند">پیوند</button>
                        <button type="button" data-editor-command="unlink" aria-label="حذف پیوند" title="حذف پیوند">حذف پیوند</button>
                        <button type="button" data-editor-command="table" aria-label="جدول" title="افزودن جدول">جدول</button>
                        <button type="button" data-editor-command="table-row" aria-label="افزودن ردیف" title="افزودن ردیف">+ ردیف</button>
                        <button type="button" data-editor-command="table-column" aria-label="افزودن ستون" title="افزودن ستون">+ ستون</button>
                        <button type="button" data-editor-command="table-delete" aria-label="حذف جدول" title="حذف جدول">حذف جدول</button>
                        <button type="button" data-editor-command="image" aria-label="تصویر" title="افزودن تصویر">تصویر</button>
                        <button type="button" data-editor-command="direction-rtl" aria-label="نوشتار راست‌به‌چپ" title="راست‌به‌چپ">RTL</button>
                        <button type="button" data-editor-command="direction-ltr" aria-label="نوشتار چپ‌به‌راست" title="چپ‌به‌راست">LTR</button>
                        <button type="button" data-editor-command="undo" aria-label="واگرد" title="واگرد">↶</button>
                        <button type="button" data-editor-command="redo" aria-label="ازنو" title="ازنو">↷</button>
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
                    <label class="content-wide" data-content-field>خلاصه تغییر<input name="change_summary" maxlength="1000"></label>
                    <label data-taxonomy-only hidden>عنوان<input name="name" maxlength="150"></label>
                    <label class="content-wide" data-taxonomy-only hidden>توضیحات<textarea name="description" rows="3"></textarea></label>
                    <input type="hidden" name="lock_version">
                </div>
            </section>
            <section class="content-editor-pane editor-placeholder-pane" data-editor-pane="seo" role="tabpanel" hidden>
                <h3>تنظیمات سئو</h3><p>این بخش در مرحله بعد تکمیل می‌شود. در حال حاضر عنوان و نامک محتوا از اطلاعات اصلی استفاده می‌کنند.</p>
            </section>
            <section class="content-editor-pane" data-editor-pane="history" role="tabpanel" hidden>
                <div class="editor-history-list" data-editor-history-list><p>نسخه‌های ذخیره‌شده پس از انتخاب یک مورد نمایش داده می‌شوند.</p></div>
            </section>
        </form>
    </section>
    <dialog class="content-dialog" data-content-history>
        <div class="content-history"><div class="panel-heading"><div><span class="eyebrow">تاریخچه</span><h2>نسخه‌های محتوا</h2></div><button class="icon-button" type="button" data-history-close aria-label="بستن">×</button></div><div data-history-body></div></div>
    </dialog>
    <dialog class="content-dialog" data-content-preview-dialog>
        <div class="content-history"><div class="panel-heading"><h2>پیش‌نمایش متن</h2><button class="icon-button" type="button" data-preview-close aria-label="بستن">×</button></div><article class="content-preview-text" data-preview-text></article></div>
    </dialog>
</section>
