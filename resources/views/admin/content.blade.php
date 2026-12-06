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
    <dialog class="content-dialog" data-content-editor>
        <form class="content-editor" data-content-form data-dirty-form data-prevent-duplicate>
            <div class="panel-heading"><div><span class="eyebrow" data-editor-eyebrow>مدیریت محتوا</span><h2 data-editor-title>مورد جدید</h2></div><button class="icon-button" type="button" data-content-close aria-label="بستن">×</button></div>
            <div class="content-form-grid">
                <label data-content-field>عنوان<input name="title" maxlength="255" required></label>
                <label>نامک<input name="slug" maxlength="190"></label>
                <label class="content-wide" data-content-field>متن<textarea name="body" rows="10" required></textarea></label>
                <label data-content-field>قالب متن<select name="body_format"><option value="html">HTML پاک‌سازی‌شده</option><option value="text">متن ساده</option></select></label>
                <label data-taxonomy-only hidden>عنوان<input name="name" maxlength="150"></label>
                <label class="content-wide" data-taxonomy-only hidden>توضیحات<textarea name="description" rows="3"></textarea></label>
                <label data-post-only>خلاصه<input name="excerpt" maxlength="5000"></label>
                <label data-post-only>دسته‌بندی‌ها<select name="category_ids" multiple size="4"></select></label>
                <label data-post-only>برچسب‌ها<select name="tag_ids" multiple size="4"></select></label>
                <label data-page-only>صفحه والد<select name="parent_id"><option value="">بدون والد</option></select></label>
                <label data-content-field>وضعیت پس از ذخیره<select name="desired_status"><option value="draft">پیش‌نویس</option><option value="pending_review">ارسال برای بررسی</option><option value="approved">تأیید</option><option value="scheduled">زمان‌بندی</option><option value="published">انتشار</option></select></label>
                <label data-scheduled-at>زمان انتشار<input name="scheduled_at" type="datetime-local"></label>
                <label class="content-wide" data-content-field>خلاصه تغییر<input name="change_summary" maxlength="1000"></label>
                <input type="hidden" name="lock_version">
            </div>
            <div class="content-dialog-actions"><button class="secondary-button" type="button" data-content-preview>پیش‌نمایش متن</button><button class="secondary-button" type="button" data-content-close>انصراف</button><button class="primary-button" type="submit">ذخیره</button></div>
        </form>
    </dialog>
    <dialog class="content-dialog" data-content-history>
        <div class="content-history"><div class="panel-heading"><div><span class="eyebrow">تاریخچه</span><h2>نسخه‌های محتوا</h2></div><button class="icon-button" type="button" data-history-close aria-label="بستن">×</button></div><div data-history-body></div></div>
    </dialog>
    <dialog class="content-dialog" data-content-preview-dialog>
        <div class="content-history"><div class="panel-heading"><h2>پیش‌نمایش متن</h2><button class="icon-button" type="button" data-preview-close aria-label="بستن">×</button></div><article class="content-preview-text" data-preview-text></article></div>
    </dialog>
</section>
