(function () {
    'use strict';

    var shell = document.querySelector('[data-admin-shell]');
    if (!shell) return;

    var content = shell.querySelector('[data-admin-content]');
    var title = shell.querySelector('[data-page-title]');
    var subtitle = shell.querySelector('[data-page-subtitle]');
    var documentTitle = document.querySelector('[data-page-document-title]');
    var shellCreateButton = shell.querySelector('[data-shell-create]');
    var toastRegion = shell.querySelector('[data-toast-region]');
    var confirmDialog = shell.querySelector('[data-confirm-dialog]');
    var dialogTitle = shell.querySelector('[data-dialog-title]');
    var dialogMessage = shell.querySelector('[data-dialog-message]');
    var toastLifetime = 3000;
    var eventListeners = {};
    var dashboardMarkup = content ? content.innerHTML : '';
    var permissionList = [];
    var scrollPositions = {};
    var currentRoute = 'dashboard';
    var historyIndex = Number.isInteger(history.state && history.state.adminIndex) ? history.state.adminIndex : 0;
    history.replaceState({ ...(history.state || {}), adminRoute: routeFromUrl(), adminIndex: historyIndex }, '', window.location.href);

    try { permissionList = JSON.parse(shell.dataset.permissions || '[]'); } catch (error) { permissionList = []; }

    var routes = {
        dashboard: { title: 'داشبورد', subtitle: 'نمای کلی وضعیت سایت و دسترسی سریع به بخش‌های مدیریتی', permission: null },
        posts: { title: 'مطالب', subtitle: 'مدیریت و انتشار مطالب سایت', permission: 'posts.view' },
        pages: { title: 'صفحات', subtitle: 'مدیریت صفحات مستقل و ثابت سایت', permission: 'pages.view' },
        media: { title: 'رسانه', subtitle: 'مدیریت تصاویر و فایل‌های رسانه‌ای', permission: 'media.view' },
        comments: { title: 'دیدگاه‌ها', subtitle: 'بررسی و مدیریت دیدگاه‌های کاربران', permission: 'comments.view' },
        messages: { title: 'پیام‌ها', subtitle: 'صندوق پیام‌ها در زیرساخت پنل آماده اتصال است', permission: 'messages.view' },
        users: { title: 'کاربران', subtitle: 'مدیریت کاربران و سطوح دسترسی', permission: 'users.view' },
        settings: { title: 'تنظیمات', subtitle: 'تنظیمات مرکزی سایت و ماژول‌ها', permission: 'settings.view' }
    };

    function on(eventName, callback) {
        eventListeners[eventName] = eventListeners[eventName] || [];
        eventListeners[eventName].push(callback);
        return function () { eventListeners[eventName] = (eventListeners[eventName] || []).filter(function (item) { return item !== callback; }); };
    }

    function emit(eventName, detail) {
        (eventListeners[eventName] || []).forEach(function (callback) { callback(detail); });
        document.dispatchEvent(new CustomEvent('modularcms:admin:' + eventName, { detail: detail }));
    }

    function toast(message, options) {
        options = options || {};
        var item = document.createElement('div');
        item.className = 'toast';
        item.dataset.type = options.type || 'info';
        var text = document.createElement('span');
        text.textContent = message;
        item.appendChild(text);
        var close = document.createElement('button');
        close.type = 'button';
        close.setAttribute('aria-label', 'بستن پیام');
        close.textContent = '×';
        close.addEventListener('click', function () { dismissToast(item); });
        item.appendChild(close);
        toastRegion.appendChild(item);
        if (!options.persistent) window.setTimeout(function () { dismissToast(item); }, toastLifetime - 220);
        return item;
    }

    function dismissToast(item) {
        if (!item.isConnected || item.classList.contains('is-leaving')) return;
        item.classList.add('is-leaving');
        window.setTimeout(function () { if (item.isConnected) item.remove(); }, 220);
    }

    function confirmAction(message, heading) {
        if (!confirmDialog || typeof confirmDialog.showModal !== 'function') return Promise.resolve(window.confirm(message));
        dialogTitle.textContent = heading || 'تأیید عملیات';
        dialogMessage.textContent = message || 'آیا از انجام این عملیات مطمئن هستید؟';
        return new Promise(function (resolve) {
            confirmDialog.addEventListener('close', function () { resolve(confirmDialog.returnValue === 'confirm'); }, { once: true });
            confirmDialog.showModal();
        });
    }

    function routeFromUrl() {
        var url = new URL(window.location.href);
        return routes[url.searchParams.get('view')] ? url.searchParams.get('view') : 'dashboard';
    }

    function routeAllowed(route) {
        return !routes[route].permission || permissionList.indexOf(routes[route].permission) !== -1;
    }

    function renderRoute(route, pushState) {
        route = routes[route] ? route : 'dashboard';
        if (!routeAllowed(route)) {
            toast('شما مجوز مشاهده این بخش را ندارید.', { type: 'error', persistent: true });
            route = 'dashboard';
        }
        if (pushState) {
            var nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('view', route);
            historyIndex += 1;
            window.history.pushState({ adminRoute: route, adminIndex: historyIndex }, '', nextUrl);
        }
        scrollPositions[currentRoute] = window.scrollY;
        currentRoute = route;
        var definition = routes[route];
        if (shellCreateButton) shellCreateButton.hidden = route === 'users';
        title.textContent = definition.title;
        subtitle.textContent = definition.subtitle;
        documentTitle.textContent = definition.title + ' | ' + shell.dataset.cmsName;
        document.querySelectorAll('[data-admin-route]').forEach(function (link) {
            link.classList.toggle('is-active', link.dataset.adminRoute === route);
        });
        if (route === 'dashboard') {
            content.innerHTML = dashboardMarkup;
        } else if (route === 'users') {
            var identityTemplate = document.querySelector('[data-identity-template]');
            content.innerHTML = identityTemplate ? identityTemplate.innerHTML : '<section class="panel-card"><p>بخش مدیریت هویت در دسترس نیست.</p></section>';
            initializeIdentity(content.querySelector('[data-identity-panel]'));
        } else {
            content.innerHTML = '<section class="panel-card module-placeholder"><div class="placeholder-mark" aria-hidden="true">⌁</div><span class="eyebrow">زیرساخت آماده است</span><h2>ماژول «' + definition.title + '» در مرحله بعد تکمیل می‌شود</h2><p>ناوبری، احراز هویت، مجوزها و پوسته واکنش‌گرا برای این بخش آماده است. عملیات تخصصی این ماژول خارج از محدوده فاز ۵.۱ است.</p><button class="secondary-button" type="button" data-admin-route="dashboard">بازگشت به داشبورد</button></section>';
        }
        window.scrollTo({ top: scrollPositions[route] || 0, behavior: 'auto' });
        emit('route-changed', { route: route });
    }

    document.addEventListener('click', function (event) {
        var routeLink = event.target.closest('[data-admin-route]');
        if (routeLink && routeLink.origin === window.location.origin) {
            event.preventDefault();
            var dirtyForm = document.querySelector('[data-dirty-form][data-dirty="true"]');
            if (dirtyForm) {
                confirmAction('فرم ذخیره‌نشده است. آیا بدون ذخیره خارج می‌شوید؟', 'خروج از فرم').then(function (confirmed) {
                    if (confirmed) {
                        dirtyForm.dataset.dirty = 'false';
                        renderRoute(routeLink.dataset.adminRoute, true);
                    }
                });
            } else {
                renderRoute(routeLink.dataset.adminRoute, true);
            }
            return;
        }
        var confirmTrigger = event.target.closest('[data-confirm]');
        if (confirmTrigger) {
            event.preventDefault();
            confirmAction(confirmTrigger.dataset.confirm, confirmTrigger.dataset.confirmTitle).then(function (confirmed) {
                if (!confirmed) return;
                if (confirmTrigger instanceof HTMLAnchorElement && confirmTrigger.href) window.location.assign(confirmTrigger.href);
                else confirmTrigger.dispatchEvent(new CustomEvent('modularcms:confirmed', { bubbles: true }));
            });
            return;
        }
        var toastTrigger = event.target.closest('[data-toast]');
        if (toastTrigger && !routeLink) toast(toastTrigger.dataset.toast, { type: toastTrigger.dataset.toastType || 'info', persistent: toastTrigger.dataset.toastPersistent === 'true' });
    });

    window.addEventListener('popstate', function (event) {
        var dirtyForm = document.querySelector('[data-dirty-form][data-dirty="true"], [data-identity-form][data-dirty="true"]');
        var destinationIndex = Number.isInteger(event.state && event.state.adminIndex) ? event.state.adminIndex : historyIndex - 1;
        if (dirtyForm && !window.confirm('فرم ذخیره‌نشده است. از صفحه خارج می‌شوید؟')) {
            history.go(historyIndex - destinationIndex);
            return;
        }
        if (dirtyForm) dirtyForm.dataset.dirty = 'false';
        historyIndex = destinationIndex;
        renderRoute(routeFromUrl(), false);
    });

    var theme = localStorage.getItem('modular-cms-admin-theme') || 'dark';
    function applyTheme(value) {
        theme = value === 'light' ? 'light' : 'dark';
        shell.dataset.theme = theme;
        document.documentElement.dataset.adminTheme = theme;
        document.documentElement.style.colorScheme = theme;
    }
    applyTheme(theme);
    shell.querySelector('[data-theme-toggle]')?.addEventListener('click', function () {
        var next = theme === 'light' ? 'dark' : 'light';
        applyTheme(next);
        localStorage.setItem('modular-cms-admin-theme', theme);
        emit('theme-changed', { theme: theme });
        toast(theme === 'light' ? 'تم روشن فعال شد.' : 'تم تاریک فعال شد.');
    });

    var sidebarState = localStorage.getItem('modular-cms-admin-sidebar') === 'collapsed';
    shell.dataset.sidebarCollapsed = sidebarState ? 'true' : 'false';
    shell.querySelector('[data-sidebar-toggle]')?.addEventListener('click', function () {
        var collapsed = shell.dataset.sidebarCollapsed !== 'true';
        shell.dataset.sidebarCollapsed = collapsed ? 'true' : 'false';
        localStorage.setItem('modular-cms-admin-sidebar', collapsed ? 'collapsed' : 'expanded');
        emit('sidebar-changed', { collapsed: collapsed });
    });

    var moreMenu = shell.querySelector('[data-more-menu]');
    shell.querySelector('[data-more-toggle]')?.addEventListener('click', function () {
        moreMenu.hidden = !moreMenu.hidden;
    });
    document.addEventListener('click', function (event) {
        if (moreMenu && !moreMenu.hidden && !event.target.closest('[data-more-menu], [data-more-toggle]')) moreMenu.hidden = true;
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && moreMenu) moreMenu.hidden = true; });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form.matches('[data-logout-form]')) {
            event.preventDefault();
            if (form.dataset.submitting === 'true') return;
            form.dataset.submitting = 'true';
            var logoutButton = form.querySelector('button[type="submit"]');
            if (logoutButton) logoutButton.disabled = true;
            fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: new FormData(form)
            }).then(function (response) {
                if (!response.ok) throw new Error('خروج از حساب انجام نشد.');
                window.location.replace('/login');
            }).catch(function (error) {
                form.dataset.submitting = 'false';
                if (logoutButton) logoutButton.disabled = false;
                toast(error.message, { type: 'error', persistent: true });
            });
            return;
        }
        if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
        if (form.dataset.preventDuplicate === 'true') {
            form.dataset.submitting = 'true';
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) { button.disabled = true; button.dataset.previousText = button.textContent; button.textContent = 'در حال پردازش…'; });
            emit('form-submitting', { form: form });
        }
        form.dataset.dirty = 'false';
    });

    document.addEventListener('input', function (event) {
        if (event.target.closest('[data-dirty-form]')) event.target.closest('[data-dirty-form]').dataset.dirty = 'true';
    });
    window.addEventListener('beforeunload', function (event) {
        if (document.querySelector('[data-dirty-form][data-dirty="true"], [data-identity-form][data-dirty="true"]')) { event.preventDefault(); event.returnValue = ''; }
    });

    window.ModularCMSAdmin = {
        events: { on: on, emit: emit },
        toast: toast,
        confirm: confirmAction,
        navigate: function (route) { renderRoute(route, true); },
        permissions: permissionList.slice(),
        polling: { enabled: false }
    };

    renderRoute(routeFromUrl(), false);

    function initializeIdentity(panel) {
        if (!panel) return;
        var base = panel.dataset.apiBase;
        var csrfToken = panel.dataset.csrf;
        var body = panel.querySelector('[data-identity-content]');
        var notice = panel.querySelector('[data-identity-notice]');
        var title = panel.querySelector('[data-identity-title]');
        var createButton = panel.querySelector('[data-identity-create]');
        var activeTab = 'users';
        var loadSequence = 0;
        var cache = {};
        var names = { users: 'کاربران', agents: 'عامل‌ها', access: 'نقش‌ها و مجوزها', tokens: 'توکن‌های API', sessions: 'نشست‌های کاربران', events: 'سوابق امنیتی', 'two-factor': 'تأیید دومرحله‌ای' };
        var paths = { users: '/users', agents: '/agents', access: '/access', tokens: '/tokens', events: '/events' };

        function escapeHtml(value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]; });
        }
        function message(text, isError, persistent) {
            notice.hidden = false;
            notice.className = 'identity-notice' + (isError ? ' is-error' : '');
            notice.textContent = text;
            if (!persistent) window.setTimeout(function () { notice.hidden = true; }, 3000);
        }
        async function api(path, options) {
            options = options || {};
            var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken };
            if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
            var response = await fetch(base + path, { method: options.method || 'GET', credentials: 'same-origin', headers: headers, body: options.body instanceof FormData ? options.body : (options.body ? JSON.stringify(options.body) : undefined) });
            var result = await response.json().catch(function () { return {}; });
            if (!response.ok) throw new Error(result.message || 'درخواست انجام نشد. مجوز و ورودی‌ها را بررسی کنید.');
            return result;
        }
        async function authApi(path, payload) {
            var response = await fetch(path, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(payload || {}) });
            var result = await response.json().catch(function () { return {}; });
            if (!response.ok) throw new Error(result.message || 'درخواست احراز هویت انجام نشد.');
            return result;
        }
        function setLoading(label) {
            body.innerHTML = '<div class="identity-loading"><span class="loading-spinner"></span> ' + escapeHtml(label || 'در حال دریافت اطلاعات…') + '</div>';
        }
        function empty(text) { return '<div class="panel-card empty-state">' + escapeHtml(text) + '</div>'; }
        function table(headers, rows, pagination) {
            if (!rows.length) return empty('موردی برای نمایش وجود ندارد.');
            var pager = pagination && pagination.last_page > 1 ? '<nav class="identity-pagination" aria-label="صفحه‌بندی"><button type="button" data-list-page="' + Math.max(1, pagination.current_page - 1) + '" class="mini-button"' + (pagination.current_page === 1 ? ' disabled' : '') + '>قبلی</button><span>صفحه ' + pagination.current_page + ' از ' + pagination.last_page + '</span><button type="button" data-list-page="' + Math.min(pagination.last_page, pagination.current_page + 1) + '" class="mini-button"' + (pagination.current_page === pagination.last_page ? ' disabled' : '') + '>بعدی</button></nav>' : '';
            return '<div class="identity-table-wrap"><table class="identity-table"><thead><tr>' + headers.map(function (item) { return '<th>' + escapeHtml(item) + '</th>'; }).join('') + '</tr></thead><tbody>' + rows.join('') + '</tbody></table></div>' + pager;
        }
        function selectedTargetFields() {
            return '<label>نوع حساب<select name="target_type"><option value="human">کاربر</option><option value="agent">عامل</option></select></label><label>شناسه حساب<input name="target_id" inputmode="numeric" required></label>';
        }
        function renderUsers(data) {
            var list = data.users.data || [];
            cache.users = list;
            createButton.hidden = !permissionList.includes('users.create');
            createButton.textContent = '＋ افزودن کاربر';
            var rows = list.map(function (user) {
                var owner = user.owner_record || user.id === (data.owner_id || null);
                var actions = owner ? '<span class="owner-pill">Owner</span>' : '<div class="inline-actions">' + (permissionList.includes('sessions.view') ? '<button class="mini-button" data-user-sessions="' + user.id + '">نشست‌ها</button>' : '') + (user.status === 'active' ? (permissionList.includes('users.suspend') ? '<button class="mini-button is-danger" data-user-action="suspend" data-id="' + user.id + '">تعلیق</button>' : '') : (permissionList.includes('users.update') ? '<button class="mini-button" data-user-action="activate" data-id="' + user.id + '">فعال‌سازی</button>' : '')) + '</div>';
                return '<tr><td><strong>' + escapeHtml(user.name) + '</strong><small>' + escapeHtml(user.email) + '</small></td><td>' + escapeHtml(user.status) + '</td><td>' + (user.two_factor_authentication && user.two_factor_authentication.enabled_at ? 'فعال' : 'غیرفعال') + '</td><td>' + escapeHtml((user.roles || []).map(function (role) { return role.name; }).join('، ') || '—') + '</td><td>' + escapeHtml(user.access_expires_at || 'بدون انقضا') + '</td><td>' + actions + '</td></tr>';
            });
            body.innerHTML = table(['حساب', 'وضعیت', 'دومرحله‌ای', 'نقش‌ها', 'انقضای دسترسی', 'عملیات'], rows, data.users);
        }
        function renderAgents(data) {
            var list = data.agents.data || [];
            cache.agents = list;
            createButton.hidden = !permissionList.includes('agents.create');
            createButton.textContent = '＋ افزودن عامل';
            body.innerHTML = table(['عامل', 'مسئول', 'وضعیت', 'محدودیت درخواست', 'انقضا', 'عملیات'], list.map(function (agent) {
                var action = agent.status === 'active' ? (permissionList.includes('agents.suspend') ? '<button class="mini-button is-danger" data-agent-action="suspend" data-id="' + agent.id + '">تعلیق</button>' : '') : (permissionList.includes('agents.update') ? '<button class="mini-button" data-agent-action="activate" data-id="' + agent.id + '">فعال‌سازی</button>' : '');
                return '<tr><td><strong>' + escapeHtml(agent.name) + '</strong><small>' + escapeHtml(agent.identifier) + '</small></td><td>' + escapeHtml(agent.responsible_user ? agent.responsible_user.name : '—') + '</td><td>' + escapeHtml(agent.status) + '</td><td>' + escapeHtml(agent.rate_limit_per_minute) + ' در دقیقه</td><td>' + escapeHtml(agent.access_expires_at || 'بدون انقضا') + '</td><td>' + action + '</td></tr>';
            }), data.agents);
        }
        function renderAccess(data) {
            cache.access = data;
            createButton.hidden = !permissionList.includes('roles.create');
            createButton.textContent = '＋ نقش سفارشی';
            var roles = data.roles.map(function (role) { return '<option value="' + role.id + '">' + escapeHtml(role.name) + ' (' + escapeHtml(role.subject_type) + ')</option>'; }).join('');
            var perms = data.permissions.filter(function (p) { return !p.is_owner_only && permissionList.includes(p.slug); }).map(function (p) { return '<option value="' + p.id + '">' + escapeHtml(p.slug) + '</option>'; }).join('');
            var roleRows = data.roles.map(function (role) { return '<tr><td>' + escapeHtml(role.name) + '</td><td>' + escapeHtml(role.slug) + '</td><td>' + escapeHtml(role.subject_type) + '</td><td>' + (role.is_system ? 'سیستمی' : 'سفارشی') + '</td><td>' + escapeHtml((role.permissions || []).map(function (p) { return p.slug; }).join('، ') || '—') + '</td></tr>'; });
            var rolePermissionForm = permissionList.includes('permissions.assign') ? '<form class="panel-card identity-form" data-identity-form="role-permission"><h3>تعیین مجوز نقش</h3><label>نقش سفارشی<select name="role_id" required>' + data.roles.filter(function (r) { return !r.is_system && !r.is_owner_role; }).map(function (r) { return '<option value="' + r.id + '">' + escapeHtml(r.name) + '</option>'; }).join('') + '</select></label><label>مجوز<select name="permission_id" required>' + perms + '</select></label><label>اثر<select name="effect"><option value="allow">اجازه</option><option value="deny">منع صریح</option></select></label><label>شروع اعتبار<input name="starts_at" type="datetime-local"></label><label>پایان اعتبار<input name="ends_at" type="datetime-local"></label><button class="primary-button">ثبت در نقش</button></form>' : '';
            body.innerHTML = '<div class="identity-forms"><form class="panel-card identity-form" data-identity-form="assign-role"><h3>واگذاری نقش</h3>' + selectedTargetFields() + '<label>نقش<select name="role_id" required>' + roles + '</select></label><label>اثر<select name="effect"><option value="allow">اجازه</option><option value="deny">منع صریح</option></select></label><button class="primary-button">ذخیره نقش</button></form><form class="panel-card identity-form" data-identity-form="assign-permission"><h3>مجوز جزئی و زمان‌دار</h3>' + selectedTargetFields() + '<label>مجوز<select name="permission_id" required>' + perms + '</select></label><label>اثر<select name="effect"><option value="allow">اجازه</option><option value="deny">منع صریح</option></select></label><label>شروع اعتبار<input name="starts_at" type="datetime-local"></label><label>پایان اعتبار<input name="ends_at" type="datetime-local"></label><button class="primary-button">ثبت مجوز</button></form>' + rolePermissionForm + '</div>' + table(['نام نقش', 'شناسه', 'نوع', 'دسته', 'مجوزها'], roleRows);
        }
        function renderTokens(data) {
            cache.tokens = data.tokens.data || [];
            createButton.hidden = !permissionList.includes('tokens.create');
            createButton.textContent = '＋ صدور توکن';
            var rows = cache.tokens.map(function (token) {
                var status = token.revoked_at ? 'لغوشده' : (token.expires_at && new Date(token.expires_at) < new Date() ? 'منقضی' : 'فعال');
                var actions = status === 'فعال' ? (permissionList.includes('tokens.rotate') ? '<button class="mini-button" data-token-action="rotate" data-id="' + token.id + '">چرخش</button>' : '') + (permissionList.includes('tokens.revoke') ? '<button class="mini-button is-danger" data-token-action="revoke" data-id="' + token.id + '">لغو</button>' : '') : '';
                return '<tr><td>' + escapeHtml(token.name) + '</td><td>' + escapeHtml(token.tokenable_type.split('\\').pop()) + ' #' + escapeHtml(token.tokenable_id) + '</td><td><code>' + escapeHtml((token.abilities || []).join(', ')) + '</code></td><td>' + escapeHtml(status) + '</td><td>' + escapeHtml(token.expires_at || 'بدون انقضا') + '</td><td>' + actions + '</td></tr>';
            });
            body.innerHTML = table(['نام', 'صاحب', 'اختیارات', 'وضعیت', 'انقضا', 'عملیات'], rows, data.tokens);
        }
        function renderEvents(data) {
            var rows = (data.security_events || []).map(function (event) { return '<tr><td>' + escapeHtml(event.event) + '</td><td>' + escapeHtml(event.actor_type || 'سیستم') + ' #' + escapeHtml(event.actor_id || '—') + '</td><td>' + (event.success ? 'موفق' : 'ردشده') + '</td><td>' + escapeHtml(event.ip_address || '—') + '</td><td>' + escapeHtml(event.created_at) + '</td></tr>'; });
            body.innerHTML = '<h3>رویدادهای امنیتی</h3>' + table(['رویداد', 'عامل', 'نتیجه', 'IP', 'زمان'], rows);
        }
        async function loadSessions(userId) {
            var sequence = ++loadSequence;
            setLoading('در حال دریافت نشست‌ها…');
            try {
                var result = await api('/users/' + encodeURIComponent(userId) + '/sessions');
                if (sequence !== loadSequence) return;
                body.innerHTML = table(['نشست', 'IP', 'مرورگر', 'آخرین فعالیت', 'عملیات'], result.sessions.map(function (session) { return '<tr><td><code>' + escapeHtml(session.id.slice(0, 10)) + '…</code></td><td>' + escapeHtml(session.ip_address || '—') + '</td><td>' + escapeHtml(session.user_agent || '—') + '</td><td>' + escapeHtml(new Date(session.last_activity * 1000).toLocaleString('fa-IR')) + '</td><td><button class="mini-button is-danger" data-session-revoke="' + escapeHtml(session.id) + '" data-user-id="' + escapeHtml(userId) + '">لغو نشست</button></td></tr>'; }));
            } catch (error) { if (sequence !== loadSequence) return; message(error.message, true, true); body.innerHTML = empty(error.message); }
        }
        async function loadTab(tab, page) {
            var sequence = ++loadSequence;
            activeTab = tab;
            title.textContent = names[tab] || names.users;
            panel.querySelectorAll('[data-identity-tab]').forEach(function (button) { button.classList.toggle('is-active', button.dataset.identityTab === tab); button.setAttribute('aria-selected', button.dataset.identityTab === tab ? 'true' : 'false'); });
            if (tab === 'two-factor') {
                createButton.hidden = true;
                setLoading('در حال بررسی وضعیت امنیت حساب…');
                try { var twoFactor = await authApi('/auth/me'); if (sequence !== loadSequence) return; renderTwoFactor(twoFactor.user.two_factor_enabled); }
                catch (error) { if (sequence !== loadSequence) return; body.innerHTML = empty(error.message); message(error.message, true, true); }
                return;
            }
            if (tab === 'sessions') {
                createButton.hidden = true;
                cache.users = cache.users || [];
                setLoading('یک کاربر را برای مشاهده نشست‌ها انتخاب کنید.');
                try { var users = await api('/users'); if (sequence !== loadSequence) return; cache.users = users.users.data || []; body.innerHTML = '<form class="session-picker panel-card"><label>کاربر<select name="user_id">' + cache.users.map(function (u) { return '<option value="' + u.id + '">' + escapeHtml(u.name) + ' — ' + escapeHtml(u.email) + '</option>'; }).join('') + '</select></label><button class="secondary-button">نمایش نشست‌ها</button></form><div data-session-list></div>'; }
                catch (error) { if (sequence !== loadSequence) return; message(error.message, true, true); body.innerHTML = empty(error.message); }
                return;
            }
            setLoading();
            try {
                if (tab === 'tokens') {
                    var lookup = [];
                    if (permissionList.includes('users.view') && !cache.users) lookup.push(api('/users').then(function (r) { if (sequence === loadSequence) cache.users = r.users.data || []; }));
                    if (permissionList.includes('agents.view') && !cache.agents) lookup.push(api('/agents').then(function (r) { if (sequence === loadSequence) cache.agents = r.agents.data || []; }));
                    if (permissionList.includes('roles.view') && !cache.access) lookup.push(api('/access').then(function (r) { if (sequence === loadSequence) cache.access = r; }));
                    await Promise.all(lookup);
                    if (sequence !== loadSequence) return;
                }
                var result = await api(paths[tab] + (page ? '?page=' + encodeURIComponent(page) : ''));
                if (sequence !== loadSequence || activeTab !== tab) return;
                if (tab === 'users') renderUsers(result);
                else if (tab === 'agents') renderAgents(result);
                else if (tab === 'access') renderAccess(result);
                else if (tab === 'tokens') renderTokens(result);
                else if (tab === 'events') renderEvents(result);
            } catch (error) { if (sequence !== loadSequence || activeTab !== tab) return; createButton.hidden = true; body.innerHTML = empty(error.message); message(error.message, true, true); }
        }
        function renderTwoFactor(enabled) {
            createButton.hidden = true;
            body.innerHTML = '<div class="identity-forms"><section class="panel-card identity-form"><h3>امنیت حساب جاری</h3><p>تأیید دومرحله‌ای اکنون <strong>' + (enabled ? 'فعال' : 'غیرفعال') + '</strong> است.</p><p>برای فعال‌سازی، ابتدا رمز عبور را از مسیر احراز مجدد تأیید کنید.</p><form data-2fa-setup><label>رمز عبور فعلی<input type="password" name="password" autocomplete="current-password" required></label><button class="secondary-button">آماده‌سازی کد دومرحله‌ای</button></form><div data-2fa-secret></div><form data-2fa-enable hidden><label>کد شش‌رقمی برنامه احراز هویت<input name="code" inputmode="numeric" autocomplete="one-time-code" required></label><button class="primary-button">فعال‌سازی و نمایش Recovery Code</button></form></section><section class="panel-card identity-form"><h3>غیرفعال‌سازی</h3><p>برای خاموش‌کردن، کد TOTP یا Recovery Code معتبر لازم است.</p><form data-2fa-disable><label>کد تأیید<input name="code" required></label><button class="danger-button">غیرفعال‌سازی دومرحله‌ای</button></form></section></div>';
        }
        function formDataObject(form) {
            var data = Object.fromEntries(new FormData(form).entries());
            ['access_expires_at', 'starts_at', 'ends_at', 'expires_at'].forEach(function (key) { if (data[key] === '') delete data[key]; });
            return data;
        }
        panel.addEventListener('click', async function (event) {
            var tabButton = event.target.closest('[data-identity-tab]');
            if (tabButton) {
                var dirtyForm = panel.querySelector('[data-identity-form][data-dirty="true"]');
                if (dirtyForm && !window.confirm('فرم ذخیره‌نشده است. از آن خارج می‌شوید؟')) return;
                if (dirtyForm) dirtyForm.dataset.dirty = 'false';
                return loadTab(tabButton.dataset.identityTab);
            }
            var pageButton = event.target.closest('[data-list-page]');
            if (pageButton) return loadTab(activeTab, pageButton.dataset.listPage);
            var create = event.target.closest('[data-identity-create]');
            if (create) {
                if (activeTab === 'users') body.insertAdjacentHTML('afterbegin', '<form class="panel-card identity-form identity-create-form" data-identity-form="create-user"><h3>حساب Human جدید</h3><label>نام<input name="name" required maxlength="255"></label><label>ایمیل<input type="email" name="email" required></label><label>رمز عبور موقت (حداقل ۱۲ نویسه)<input type="password" name="password" minlength="12" required></label><label>انقضای دسترسی<input type="datetime-local" name="access_expires_at"></label><button class="primary-button">ایجاد حساب</button></form>');
                else if (activeTab === 'agents') body.insertAdjacentHTML('afterbegin', '<form class="panel-card identity-form identity-create-form" data-identity-form="create-agent"><h3>عامل جدید</h3><label>نام<input name="name" required></label><label>شناسه اختیاری<input name="identifier" pattern="[A-Za-z0-9_-]+"></label><label>ارائه‌دهنده<input name="provider"></label><label>مسئول<select name="responsible_user_id"><option value="">حساب جاری</option>' + (cache.users || []).map(function (u) { return '<option value="' + u.id + '">' + escapeHtml(u.name) + '</option>'; }).join('') + '</select></label><label>انقضای دسترسی<input type="datetime-local" name="access_expires_at"></label><label>IPهای مجاز (هر خط یک IP)<textarea name="allowed_ips"></textarea></label><button class="primary-button">ایجاد عامل</button></form>');
                else if (activeTab === 'access') body.insertAdjacentHTML('afterbegin', '<form class="panel-card identity-form identity-create-form" data-identity-form="create-role"><h3>نقش سفارشی</h3><label>نام<input name="name" required></label><label>شناسه انگلیسی<input name="slug" pattern="[A-Za-z0-9_-]+" required></label><label>مربوط به<select name="subject_type"><option value="human">Human</option><option value="agent">Agent</option></select></label><label>توضیحات<textarea name="description"></textarea></label><button class="primary-button">ساخت نقش محدود</button></form>');
                else if (activeTab === 'tokens') {
                    if (!cache.access) cache.access = await api('/access');
                    var targetOptions = '<option value="self">حساب جاری</option>' + (cache.users || []).map(function (u) { return '<option value="user:' + u.id + '">کاربر: ' + escapeHtml(u.name) + '</option>'; }).join('') + (cache.agents || []).map(function (a) { return '<option value="agent:' + a.id + '">عامل: ' + escapeHtml(a.name) + '</option>'; }).join('');
                    body.insertAdjacentHTML('afterbegin', '<form class="panel-card identity-form identity-create-form" data-identity-form="create-token"><h3>صدور توکن جدید</h3><label>نام توکن<input name="name" required></label><label>صاحب توکن<select name="target">' + targetOptions + '</select></label><fieldset><legend>مجوزهای توکن</legend>' + cache.access.permissions.filter(function (p) { return permissionList.includes(p.slug) && !p.is_owner_only; }).map(function (p) { return '<label class="check-label"><input type="checkbox" name="abilities" value="' + escapeHtml(p.slug) + '">' + escapeHtml(p.slug) + '</label>'; }).join('') + '</fieldset><label>انقضا<input type="datetime-local" name="expires_at"></label><label>IPهای مجاز<textarea name="allowed_ips" placeholder="هر خط یک IP"></textarea></label><button class="primary-button">صدور توکن</button></form>');
                }
            }
            var userAction = event.target.closest('[data-user-action]');
            var agentAction = event.target.closest('[data-agent-action]');
            var tokenAction = event.target.closest('[data-token-action]');
            var sessionButton = event.target.closest('[data-user-sessions]');
            var revokeSession = event.target.closest('[data-session-revoke]');
            try {
                if (userAction) { await api('/users/' + userAction.dataset.id + '/' + userAction.dataset.userAction, { method: 'POST', body: {} }); message('وضعیت حساب به‌روزرسانی شد.'); await loadTab(activeTab); }
                if (agentAction) { await api('/agents/' + agentAction.dataset.id + '/' + agentAction.dataset.agentAction, { method: 'POST', body: {} }); message('وضعیت عامل به‌روزرسانی شد.'); await loadTab(activeTab); }
                if (tokenAction) {
                    if (tokenAction.dataset.tokenAction === 'revoke' && !await confirmAction('این توکن فوراً لغو می‌شود. ادامه می‌دهید؟', 'لغو توکن')) return;
                    var response = await api('/tokens/' + tokenAction.dataset.id + '/' + tokenAction.dataset.tokenAction, { method: 'POST', body: {} });
                    if (response.token) message('توکن خام فقط همین یک‌بار نمایش داده می‌شود: ' + response.token, false, true); else message('توکن لغو شد.');
                    await loadTab(activeTab);
                }
                if (sessionButton) await loadSessions(sessionButton.dataset.userSessions);
                if (revokeSession) { if (!await confirmAction('این نشست فوراً لغو می‌شود.', 'لغو نشست')) return; await api('/users/' + revokeSession.dataset.userId + '/sessions/' + encodeURIComponent(revokeSession.dataset.sessionRevoke), { method: 'DELETE' }); message('نشست لغو شد.'); await loadSessions(revokeSession.dataset.userId); }
            } catch (error) { message(error.message, true, true); }
        });
        panel.addEventListener('submit', async function (event) {
            var form = event.target;
            if (form.matches('[data-identity-form]')) {
                event.preventDefault();
                if (form.dataset.submitting === 'true') return;
                form.dataset.submitting = 'true';
                var submit = form.querySelector('button[type="submit"], button:not([type])'); if (submit) { submit.disabled = true; submit.dataset.label = submit.textContent; submit.textContent = 'در حال ذخیره…'; }
                try {
                    var type = form.dataset.identityForm; var data = formDataObject(form); var path = ''; var payload = data; var method = 'POST';
                    if (type === 'create-user') path = '/users';
                    if (type === 'create-agent') { path = '/agents'; data.allowed_ips = data.allowed_ips ? data.allowed_ips.split(/\r?\n/).map(function (x) { return x.trim(); }).filter(Boolean) : null; if (!data.responsible_user_id) delete data.responsible_user_id; payload = data; }
                    if (type === 'create-role') path = '/roles';
                    if (type === 'assign-role') { path = '/roles/assign'; payload = { role_id: data.role_id, effect: data.effect }; payload[data.target_type === 'human' ? 'user_id' : 'agent_id'] = data.target_id; }
                    if (type === 'assign-permission') { path = '/permissions/assign'; payload = { permission_id: data.permission_id, effect: data.effect, starts_at: data.starts_at || null, ends_at: data.ends_at || null }; payload[data.target_type === 'human' ? 'user_id' : 'agent_id'] = data.target_id; }
                    if (type === 'role-permission') { path = '/roles/' + data.role_id + '/permissions'; payload = { permission_id: data.permission_id, effect: data.effect, starts_at: data.starts_at || null, ends_at: data.ends_at || null }; }
                    if (type === 'create-token') { path = '/tokens'; payload.abilities = Array.from(form.querySelectorAll('[name="abilities"]:checked')).map(function (x) { return x.value; }); var target = data.target.split(':'); if (target[0] === 'user') payload.user_id = target[1]; if (target[0] === 'agent') payload.agent_id = target[1]; delete payload.target; payload.allowed_ips = data.allowed_ips ? data.allowed_ips.split(/\r?\n/).map(function (x) { return x.trim(); }).filter(Boolean) : null; }
                    var result = await api(path, { method: method, body: payload });
                    if (result.token) message('توکن خام؛ همین حالا آن را در جای امن ذخیره کنید. پس از بستن پیام دیگر قابل مشاهده نیست: ' + result.token, false, true);
                    else message('عملیات با موفقیت انجام شد.');
                    form.remove(); await loadTab(activeTab);
                } catch (error) { message(error.message, true, true); if (submit) { submit.disabled = false; submit.textContent = submit.dataset.label; } form.dataset.submitting = 'false'; }
            }
            if (form.matches('.session-picker')) { event.preventDefault(); await loadSessions(new FormData(form).get('user_id')); }
            if (form.matches('[data-2fa-setup]')) {
                event.preventDefault();
                try { await authApi('/auth/confirm-password', { password: new FormData(form).get('password') }); var result = await authApi('/auth/2fa/setup', {}); panel.querySelector('[data-2fa-secret]').innerHTML = '<p>این کلید را در برنامه احراز هویت وارد کنید:</p><code>' + escapeHtml(result.secret) + '</code>'; panel.querySelector('[data-2fa-enable]').hidden = false; }
                catch (error) { message(error.message, true, true); }
            }
            if (form.matches('[data-2fa-enable]')) {
                event.preventDefault();
                try { var secret = panel.querySelector('[data-2fa-secret] code').textContent; var enabledData = await authApi('/auth/2fa/enable', { secret: secret, code: new FormData(form).get('code') }); message('Recovery Codeها را همین حالا ذخیره کنید: ' + (enabledData.recovery_codes || []).join(' — '), false, true); await loadTab('two-factor'); }
                catch (error) { message(error.message, true, true); }
            }
            if (form.matches('[data-2fa-disable]')) {
                event.preventDefault();
                try { await authApi('/auth/2fa/disable', { code: new FormData(form).get('code') }); message('تأیید دومرحله‌ای غیرفعال شد.'); }
                catch (error) { message(error.message, true, true); }
            }
        });
        panel.addEventListener('input', function (event) {
            var form = event.target.closest('[data-identity-form]');
            if (form) form.dataset.dirty = 'true';
        });
        panel.addEventListener('change', function (event) {
            var form = event.target.closest('[data-identity-form]');
            if (form) form.dataset.dirty = 'true';
        });
        loadTab('users');
    }
}());
