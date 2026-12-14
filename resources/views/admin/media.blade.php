<section class="media-library" data-media-panel data-csrf="{{ csrf_token() }}">
 <div class="panel-card media-upload-panel">
  <div class="media-upload-copy"><span class="eyebrow">کتابخانه رسانه</span><h2>افزودن فایل</h2><p>تصویر و PDF؛ نسخه اصلی شما محفوظ می‌ماند.</p></div>
  <div class="media-upload-controls"><label class="file-select-control"><span>انتخاب فایل‌ها</span><input type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,application/pdf" data-media-files aria-label="انتخاب فایل‌ها"></label><input type="text" maxlength="100" placeholder="دسته‌بندی (اختیاری)" data-media-upload-category><button class="primary-button" type="button" data-media-upload>بارگذاری فایل‌ها</button></div>
  <div class="media-progress" data-media-progress hidden><div><span data-media-progress-label>آماده‌سازی…</span><strong data-media-progress-value>۰٪</strong></div><progress max="100" value="0" data-media-progress-bar></progress></div>
 </div>
 <div class="media-summary" data-media-summary></div>
 <div class="panel-card media-library-panel">
  <div class="media-toolbar"><label class="media-search"><span class="sr-only">جستجوی رسانه</span><input type="search" placeholder="جستجو در رسانه‌ها…" data-media-search></label><select data-media-type><option value="">همه انواع</option><option value="image">تصاویر</option><option value="document">اسناد</option></select><select data-media-category><option value="">همه دسته‌بندی‌ها</option></select><button class="secondary-button" type="button" data-media-layout="grid" aria-pressed="true">شبکه‌ای</button><button class="secondary-button" type="button" data-media-layout="table" aria-pressed="false">جدولی</button></div>
  <div class="media-results" data-media-results aria-live="polite"></div><nav class="identity-pagination" data-media-pagination aria-label="صفحه‌بندی رسانه"></nav>
 </div>
</section>
