<section class="identity-workspace" data-identity-panel data-api-base="{{ url('/admin/identity') }}" data-csrf="{{ csrf_token() }}">
    <div class="identity-tabs" role="tablist" aria-label="بخش‌های هویت و امنیت">
        @foreach ([['users', 'کاربران', 'users.view'], ['agents', 'عامل‌ها', 'agents.view'], ['access', 'نقش‌ها و مجوزها', 'roles.view'], ['tokens', 'توکن‌ها', 'tokens.view'], ['sessions', 'نشست‌ها', 'sessions.view'], ['events', 'سوابق امنیتی', 'audit.view'], ['two-factor', 'تأیید دومرحله‌ای', null]] as [$key, $label, $permission])
            @if ($permission === null || in_array($permission, $permissions, true))
                <button class="identity-tab{{ $loop->first ? ' is-active' : '' }}" type="button" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-identity-tab="{{ $key }}">{{ $label }}</button>
            @endif
        @endforeach
    </div>
    <div class="identity-toolbar">
        <div><span class="eyebrow">مدیریت هویت</span><h2 data-identity-title>کاربران</h2></div>
        <button class="primary-button" type="button" data-identity-create hidden>افزودن</button>
    </div>
    <div class="identity-notice" data-identity-notice hidden></div>
    <div class="identity-content" data-identity-content aria-live="polite"><div class="identity-loading"><span class="loading-spinner"></span> در حال دریافت اطلاعات…</div></div>
</section>
