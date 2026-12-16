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
    var activeRouteRefresh = null;
    var historyIndex = Number.isInteger(history.state && history.state.adminIndex) ? history.state.adminIndex : 0;
    var editorToolsBreakpoint = window.matchMedia('(max-width: 760px)');
    function syncEditorToolMenus() { document.querySelectorAll('[data-editor-toolbar] .editor-overflow-menu').forEach(function (menu) { menu.open = !editorToolsBreakpoint.matches; }); }
    editorToolsBreakpoint.addEventListener('change', syncEditorToolMenus);
    document.addEventListener('pointerdown', function (event) {
        if (!editorToolsBreakpoint.matches) return;
        document.querySelectorAll('[data-editor-toolbar] .editor-overflow-menu[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) menu.open = false;
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !editorToolsBreakpoint.matches) return;
        document.querySelectorAll('[data-editor-toolbar] .editor-overflow-menu[open]').forEach(function (menu) { menu.open = false; });
    });

    try { permissionList = JSON.parse(shell.dataset.permissions || '[]'); } catch (error) { permissionList = []; }

    var routes = {
        dashboard: { title: 'داشبورد', subtitle: 'نمای کلی وضعیت سایت و دسترسی سریع به بخش‌های مدیریتی', permission: null },
        posts: { title: 'مطالب', subtitle: 'مدیریت و انتشار مطالب سایت', permission: 'posts.view' },
        pages: { title: 'صفحات', subtitle: 'مدیریت صفحات مستقل و ثابت سایت', permission: 'pages.view' },
        categories: { title: 'دسته‌بندی‌ها', subtitle: 'سازمان‌دهی سلسله‌مراتبی مطالب', permission: 'categories.view' },
        tags: { title: 'برچسب‌ها', subtitle: 'مدیریت برچسب‌های مطالب', permission: 'tags.view' },
        media: { title: 'رسانه', subtitle: 'مدیریت تصاویر و فایل‌های رسانه‌ای', permission: 'media.view' },
        galleries: { title: 'گالری تصاویر', subtitle: 'ساخت و مدیریت آلبوم‌های تصاویر', permission: 'gallery.view' },
        comments: { title: 'دیدگاه‌ها', subtitle: 'بررسی و مدیریت دیدگاه‌های کاربران', permission: 'comments.view' },
        messages: { title: 'پیام‌ها', subtitle: 'صندوق پیام‌ها در زیرساخت پنل آماده اتصال است', permission: 'messages.view' },
        users: { title: 'کاربران', subtitle: 'مدیریت کاربران و سطوح دسترسی', permission: 'users.view' },
        settings: { title: 'تنظیمات', subtitle: 'تنظیمات مرکزی سایت و ماژول‌ها', permission: 'settings.view' },
        updates: { title: 'به‌روزرسانی', subtitle: 'بررسی وضعیت و آمادگی موتور به‌روزرسانی', permission: 'updates.view' },
        system: { title: 'سیستم', subtitle: 'سلامت هسته و وضعیت ماژول‌ها', permission: 'system.view' }
    };
    history.replaceState({ ...(history.state || {}), adminRoute: routeFromUrl(), adminIndex: historyIndex }, '', window.location.href);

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
        activeRouteRefresh = null;
        var definition = routes[route];
        if (shellCreateButton) shellCreateButton.hidden = route === 'users' || route === 'media';
        title.textContent = definition.title;
        subtitle.textContent = definition.subtitle;
        documentTitle.textContent = definition.title + ' | ' + shell.dataset.cmsName;
        document.querySelectorAll('[data-admin-route]').forEach(function (link) {
            link.classList.toggle('is-active', link.dataset.adminRoute === route);
        });
        if (route === 'dashboard') {
            content.innerHTML = dashboardMarkup;
            loadDashboardSummary();
        } else if (route === 'media') {
            var mediaTemplate = document.querySelector('[data-media-template]');
            content.innerHTML = mediaTemplate ? mediaTemplate.innerHTML : '<section class="panel-card">کتابخانه رسانه در دسترس نیست.</section>';
            initializeMedia(content.querySelector('[data-media-panel]'));
        } else if (route === 'galleries') {
            var galleryTemplate = document.querySelector('[data-gallery-template]');
            content.innerHTML = galleryTemplate ? galleryTemplate.innerHTML : '<section class="panel-card">مدیریت گالری در دسترس نیست.</section>';
            initializeGalleries(content.querySelector('[data-gallery-panel]'));
        } else if (route === 'users') {
            var identityTemplate = document.querySelector('[data-identity-template]');
            content.innerHTML = identityTemplate ? identityTemplate.innerHTML : '<section class="panel-card"><p>بخش مدیریت هویت در دسترس نیست.</p></section>';
            initializeIdentity(content.querySelector('[data-identity-panel]'));
        } else if (['posts', 'pages', 'categories', 'tags'].includes(route)) {
            var contentTemplate = document.querySelector('[data-content-template]');
            content.innerHTML = contentTemplate ? contentTemplate.innerHTML : '<section class="panel-card"><p>مدیریت محتوا در دسترس نیست.</p></section>';
            initializeContent(content.querySelector('[data-content-panel]'), route);
        } else if (route === 'comments') {
            var commentsTemplate = document.querySelector('[data-comments-template]');
            content.innerHTML = commentsTemplate ? commentsTemplate.innerHTML : '<section class="panel-card"><p>مدیریت دیدگاه در دسترس نیست.</p></section>';
            initializeComments(content.querySelector('[data-comments-panel]'));
        } else if (route === 'messages') {
            var messagesTemplate = document.querySelector('[data-messages-template]');
            content.innerHTML = messagesTemplate ? messagesTemplate.innerHTML : '<section class="panel-card"><p>صندوق پیام در دسترس نیست.</p></section>';
            initializeMessages(content.querySelector('[data-messages-panel]'));
        } else if (route === 'settings' || route === 'updates' || route === 'system') {
            var settingsTemplate = document.querySelector('[data-settings-template]');
            content.innerHTML = settingsTemplate ? settingsTemplate.innerHTML : '<section class="panel-card"><p>تنظیمات سیستم در دسترس نیست.</p></section>';
            initializeSettings(content.querySelector('[data-settings-panel]'), route);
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
            var savingForm = document.querySelector('[data-dirty-form][data-saving="true"], [data-identity-form][data-saving="true"]');
            if (savingForm) { toast('ذخیره در حال انجام است؛ کمی صبر کنید.'); return; }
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
        var savingForm = document.querySelector('[data-dirty-form][data-saving="true"], [data-identity-form][data-saving="true"]');
        var destinationIndex = Number.isInteger(event.state && event.state.adminIndex) ? event.state.adminIndex : historyIndex - 1;
        if (savingForm) { toast('ذخیره در حال انجام است؛ کمی صبر کنید.'); history.go(historyIndex - destinationIndex); return; }
        var dirtyForm = document.querySelector('[data-dirty-form][data-dirty="true"], [data-identity-form][data-dirty="true"]');
        if (dirtyForm && !window.confirm('فرم ذخیره‌نشده است. از صفحه خارج می‌شوید؟')) {
            history.go(historyIndex - destinationIndex);
            return;
        }
        if (dirtyForm) dirtyForm.dataset.dirty = 'false';
        historyIndex = destinationIndex;
        renderRoute(routeFromUrl(), false);
    });

    if (shellCreateButton) shellCreateButton.addEventListener('click', function () {
        if (currentRoute !== 'posts' && currentRoute !== 'pages') renderRoute('posts', true);
        content.querySelector('[data-content-create]')?.click();
    });

    var tableLabelFrame = null;
    new MutationObserver(function () {
        if (tableLabelFrame !== null) return;
        tableLabelFrame = requestAnimationFrame(function () {
            tableLabelFrame = null;
            content.querySelectorAll('.identity-table, .community-table').forEach(function (table) {
                var labels = Array.from(table.querySelectorAll('thead th')).map(function (cell) { return cell.textContent.trim(); });
                table.querySelectorAll('tbody tr').forEach(function (row) {
                    Array.from(row.cells).forEach(function (cell, index) { if (labels[index]) cell.dataset.label = labels[index]; });
                });
            });
        });
    }).observe(content, { childList: true, subtree: true });

    var theme = window.ModularCMSTheme.preference();
    function applyTheme(value) {
        theme = window.ModularCMSTheme.apply(value);
    }
    applyTheme(theme);
    shell.querySelector('[data-theme-toggle]')?.addEventListener('click', function () {
        var next = document.documentElement.dataset.adminTheme === 'light' ? 'dark' : 'light';
        applyTheme(next);
        window.ModularCMSTheme.save(next);
        emit('theme-changed', { theme: theme });
        toast(theme === 'light' ? 'تم روشن فعال شد.' : 'تم تاریک فعال شد.');
    });

    shell.querySelector('[data-theme-select]')?.addEventListener('change', function (event) {
        theme = window.ModularCMSTheme.save(event.target.value);
        emit('theme-changed', { theme: theme });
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
        polling: { enabled: true }
    };

    renderRoute(routeFromUrl(), false);
    startLivePolling();

    function setActiveRouteRefresh(callback) {
        activeRouteRefresh = callback;
    }

    function loadDashboardSummary() {
        if (currentRoute !== 'dashboard') return;
        fetch('/admin/dashboard', { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { if (!response.ok) throw new Error('داشبورد در دسترس نیست.'); return response.json(); })
            .then(function (data) {
                if (currentRoute !== 'dashboard') return;
                ['posts', 'active_users'].forEach(function (key) {
                    var target = content.querySelector('[data-dashboard-metric="' + key + '"]');
                    if (target && data[key] !== null && data[key] !== undefined) target.textContent = Number(data[key]).toLocaleString('fa-IR');
                });
                var health = content.querySelector('[data-dashboard-metric="health"]');
                if (health && data.health) health.textContent = data.health.status === 'ok' ? '۱۰۰٪' : 'نیازمند بررسی';
            })
            .catch(function () {});
    }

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
        setActiveRouteRefresh(function () {
            if (currentRoute === 'users' && !document.querySelector('[data-dirty-form][data-dirty="true"], [data-identity-form][data-dirty="true"]')) loadTab(activeTab);
        });
        loadTab('users');
    }

    function initializeGalleries(panel) {
        if (!panel) return;
        var rows=[], selected=[], available={}, featuredId='', editing=null, list=panel.querySelector('[data-gallery-list]'), picker=panel.querySelector('[data-gallery-picker]');
        function esc(v){var d=document.createElement('div');d.textContent=v||'';return d.innerHTML;}
            list.innerHTML = rows.length ? rows.map(function (g) { return '<article class="panel-card gallery-row"><div><strong>' + esc(g.title) + '</strong><small> · ' + g.items.length + ' تصویر</small></div><div>' + (permissionList.includes('gallery.update') ? '<button class="secondary-button" data-gedit="' + esc(g.id) + '">ویرایش</button>' : '') + (permissionList.includes('gallery.create') ? '<button class="secondary-button" data-gcopy="' + esc(g.id) + '">تکثیر</button>' : '') + (permissionList.includes('gallery.delete') ? '<button class="danger-button" data-gdelete="' + esc(g.id) + '">حذف</button>' : '') + '</div></article>'; }).join('') : '<div class="panel-card">هنوز آلبومی ساخته نشده است.</div>';
        var req = async function (url, method, body) { var headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }; if (body) headers['Content-Type'] = 'application/json'; var response = await fetch(url, { method: method || 'GET', credentials: 'same-origin', headers: headers, body: body ? JSON.stringify(body) : undefined }); var data = await response.json().catch(function () { return {}; }); if (!response.ok) throw new Error(data.message || 'درخواست انجام نشد.'); return data; };
        function renderGalleryList(data) { rows = data.data || []; list.innerHTML = rows.length ? rows.map(function (g) { return '<article class="panel-card gallery-row"><div><strong>' + esc(g.title) + '</strong><small> · ' + g.items.length + ' تصویر</small></div><div>' + (permissionList.includes('gallery.update') ? '<button class="secondary-button" data-gedit="' + esc(g.id) + '">ویرایش</button>' : '') + (permissionList.includes('gallery.create') ? '<button class="secondary-button" data-gcopy="' + esc(g.id) + '">تکثیر</button>' : '') + (permissionList.includes('gallery.delete') ? '<button class="danger-button" data-gdelete="' + esc(g.id) + '">حذف</button>' : '') + '</div></article>'; }).join('') : '<div class="panel-card">هنوز آلبومی ساخته نشده است.</div>'; }
        async function load() { try { renderGalleryList(await req('/admin/galleries')); } catch (error) { list.innerHTML = '<div class="panel-card empty-state">' + esc(error.message) + '</div>'; } }
        async function edit(g){editing=g&&g.id;featuredId=g?(g.featured_media_id||''):'';selected=g?g.items.map(function(i){return {media_id:i.media_id,title:i.title||'',description:i.description||'',alt_text:i.alt_text||'',media:i.media};}):[];panel.querySelector('[data-gallery-title]').value=g?g.title:'';panel.querySelector('[data-gallery-description]').value=g?(g.description||''):'';panel.querySelector('[data-gallery-mode]').value=g?g.display_mode:'grid';panel.querySelector('[data-gallery-columns]').value=g?g.columns:3;panel.querySelector('[data-gallery-lightbox]').checked=!g||g.lightbox;panel.querySelector('[data-gallery-editor]').hidden=false;try{var m=await req('/admin/media?type=image&per_page=100');available={};(m.data||[]).forEach(function(x){available[x.id]=x;});picker.innerHTML=(m.data||[]).map(function(x){return '<label class="gallery-pick"><input type="checkbox" value="'+x.id+'" '+(selected.some(function(i){return i.media_id===x.id;})?'checked':'')+'><img src="'+esc(x.thumbnail_url||x.url)+'" alt=""><span>'+esc(x.title||x.original_name)+'</span></label>';}).join('');}catch(e){toast(e.message,{type:'error',persistent:true});}draw();}
        function draw(){var fs=panel.querySelector('[data-gallery-featured]');fs.innerHTML='<option value="">بدون تصویر شاخص</option>'+selected.map(function(i){return '<option value="'+i.media_id+'" '+(featuredId===i.media_id?'selected':'')+'>'+(esc(i.title||i.media.original_name))+'</option>';}).join('');var box=panel.querySelector('[data-gallery-selected]');box.innerHTML=selected.map(function(i,n){return '<div class="gallery-selected-item" draggable="true" data-gi="'+n+'"><img src="'+esc(i.media.thumbnail_url||i.media.url)+'" alt=""><input data-ga="title" placeholder="عنوان تصویر" value="'+esc(i.title)+'"><input data-ga="alt_text" placeholder="متن جایگزین" value="'+esc(i.alt_text)+'"><input data-ga="description" placeholder="توضیحات تصویر" value="'+esc(i.description)+'"><button data-gup="'+n+'" aria-label="جابجایی به بالا">↑</button><button data-gdown="'+n+'" aria-label="جابجایی به پایین">↓</button></div>';}).join('');panel.querySelector('[data-gallery-preview]').innerHTML='<strong>پیش‌نمایش · '+esc(panel.querySelector('[data-gallery-title]').value)+'</strong><div class="gallery-preview-grid">'+selected.map(function(i){return '<img src="'+esc(i.media.thumbnail_url||i.media.url)+'" alt="'+esc(i.alt_text)+'">';}).join('')+'</div>';}
        panel.addEventListener('click',async function(e){if(e.target.closest('[data-gallery-new]'))edit(null);if(e.target.matches('[data-gcancel]')||e.target.closest('[data-gallery-cancel]'))panel.querySelector('[data-gallery-editor]').hidden=true;var id=e.target.dataset.gedit;if(id)edit(rows.find(function(g){return g.id===id;}));id=e.target.dataset.gcopy;if(id){try{await req('/admin/galleries/'+id+'/duplicate','POST',{});toast('آلبوم تکثیر شد.');load();}catch(x){toast(x.message,{type:'error',persistent:true});}}id=e.target.dataset.gdelete;if(id&&await confirmAction('آلبوم حذف شود؟')){try{await req('/admin/galleries/'+id,'DELETE');toast('آلبوم حذف شد.');load();}catch(x){toast(x.message,{type:'error',persistent:true});}}var n=Number(e.target.dataset.gup??e.target.dataset.gdown);if(Number.isInteger(n)&&selected[n]){var to=e.target.dataset.gup!==undefined?n-1:n+1;if(to>=0&&to<selected.length){var a=selected.splice(n,1)[0];selected.splice(to,0,a);draw();}}if(e.target.matches('[data-gallery-save]')){var d={title:panel.querySelector('[data-gallery-title]').value,description:panel.querySelector('[data-gallery-description]').value,display_mode:panel.querySelector('[data-gallery-mode]').value,columns:Number(panel.querySelector('[data-gallery-columns]').value),lightbox:panel.querySelector('[data-gallery-lightbox]').checked,featured_media_id:featuredId||null,items:selected};try{await req('/admin/galleries'+(editing?'/'+editing:''),editing?'PUT':'POST',d);toast('آلبوم ذخیره شد.');panel.querySelector('[data-gallery-editor]').hidden=true;load();}catch(x){toast(x.message,{type:'error',persistent:true});}}});
        panel.querySelector('[data-gallery-featured]').addEventListener('change',function(e){featuredId=e.target.value;draw();});panel.querySelector('[data-gallery-selected]').addEventListener('input',function(e){var item=e.target.closest('[data-gi]');if(item&&e.target.dataset.ga)selected[Number(item.dataset.gi)][e.target.dataset.ga]=e.target.value;});panel.querySelector('[data-gallery-selected]').addEventListener('dragstart',function(e){var item=e.target.closest('[data-gi]');if(item)e.dataTransfer.setData('text/plain',item.dataset.gi);});panel.querySelector('[data-gallery-selected]').addEventListener('dragover',function(e){if(e.target.closest('[data-gi]'))e.preventDefault();});panel.querySelector('[data-gallery-selected]').addEventListener('drop',function(e){var target=e.target.closest('[data-gi]');if(!target)return;e.preventDefault();var from=Number(e.dataTransfer.getData('text/plain')),to=Number(target.dataset.gi);if(Number.isInteger(from)&&Number.isInteger(to)){selected.splice(to,0,selected.splice(from,1)[0]);draw();}});picker.addEventListener('change',async function(e){var id=e.target.value;if(e.target.checked&&!selected.some(function(i){return i.media_id===id;})){var media=available[id];if(media)selected.push({media_id:id,title:'',description:'',alt_text:media.alt_text||'',media:media});}else selected=selected.filter(function(i){return i.media_id!==id;});draw();});panel.querySelector('[data-gallery-title]').addEventListener('input',function(){panel.querySelector('[data-gallery-preview] strong').textContent='پیش‌نمایش · '+panel.querySelector('[data-gallery-title]').value;});if(!permissionList.includes('gallery.create'))panel.querySelector('[data-gallery-new]').hidden=true;if(!permissionList.includes('gallery.update'))panel.dataset.readonly='true';setActiveRouteRefresh(function () { if (currentRoute === 'galleries' && !document.querySelector('[data-dirty-form][data-dirty="true"]')) load(); });load();
    }

    function initializeContent(panel, initialKind) {
        if (!panel) return;
        var base = panel.dataset.apiBase;
        var csrf = panel.dataset.csrf;
        var results = panel.querySelector('[data-content-results]');
        var editor = panel.querySelector('[data-content-editor-screen]');
        var form = panel.querySelector('[data-content-form]');
        var historyDialog = panel.querySelector('[data-content-history]');
        var previewDialog = panel.querySelector('[data-content-preview-dialog]');
        var richEditor = null;
        var editorOpen = false;
        var autosaveTimer = null;
        var lastSavedFingerprint = '';
        var saveInFlight = false;
        var kind = initialKind;
        var page = 1;
        var sequence = 0;
        var records = [];
        var editing = null;
        var listMeta = {};
        var taxonomyLoaded = false;
        var taxonomyOptions = { categories: [], tags: [] };
        var pageOptionsLoaded = false;
        var pageOptions = [];
        var assetDialog = panel.querySelector('[data-editor-assets-dialog]');
        var assetPicker = panel.querySelector('[data-editor-asset-picker]');
        var assetUpload = panel.querySelector('[data-editor-image-upload]');
        var galleryModeField = panel.querySelector('[data-editor-gallery-mode]');
        var galleryDisplay = panel.querySelector('[data-editor-gallery-display]');
        var galleryCreate = panel.querySelector('[data-editor-gallery-create]');
        var assetDialogMode = 'image';
        var selectedAssets = [];
        var selectedGallery = null;
        var availableAssets = [];
        var assetSequence = 0;
        var can = function (permission) { return permissionList.indexOf(permission) !== -1; };
        var isTaxonomy = function () { return kind === 'categories' || kind === 'tags'; };
        var escape = function (value) { return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]; }); };
        var label = function (key) { return ({ posts: 'مطلب', pages: 'صفحه', categories: 'دسته‌بندی', tags: 'برچسب' })[key]; };
        var stateLabel = function (state) { return ({ draft: 'پیش‌نویس', pending_review: 'در انتظار بررسی', approved: 'تأییدشده', scheduled: 'زمان‌بندی‌شده', published: 'منتشرشده', archived: 'بایگانی' })[state] || state || '—'; };

        async function api(path, options) {
            options = options || {};
            var headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf };
            if (options.body) headers['Content-Type'] = 'application/json';
            var response = await fetch(base + path, { method: options.method || 'GET', credentials: 'same-origin', headers: headers, body: options.body ? JSON.stringify(options.body) : undefined });
            var data = await response.json().catch(function () { return {}; });
            if (!response.ok) throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || 'درخواست انجام نشد.');
            return data;
        }
        function toastError(error) { toast(error.message || 'خطا در اجرای درخواست.', { type: 'error', persistent: true }); }
        function queryString() {
            var params = new URLSearchParams({ page: String(page), per_page: '20' });
            var search = panel.querySelector('[data-content-search]').value.trim();
            var status = panel.querySelector('[data-content-status]').value;
            if (search) params.set('q', search);
            if (status && !isTaxonomy()) params.set('status', status);
            var sort = panel.querySelector('[data-content-sort]').value.split(':');
            params.set('sort', sort[0]);
            params.set('direction', sort[1]);
            if (kind === 'posts') {
                var categoryId = panel.querySelector('[data-content-category-filter]').value;
                var tagId = panel.querySelector('[data-content-tag-filter]').value;
                if (categoryId) params.set('category_id', categoryId);
                if (tagId) params.set('tag_id', tagId);
            }
            if (panel.querySelector('[data-content-trash]').checked && !isTaxonomy()) params.set('trashed', '1');
            return '?' + params.toString();
        }
        function setLoading() {
            results.innerHTML = '<div class="content-loading"><span class="loading-spinner"></span> در حال دریافت اطلاعات…</div>';
        }
        function actionButton(action, text, id, extra) {
            return '<button type="button" class="mini-button" data-content-action="' + action + '" data-id="' + id + '"' + (extra ? ' data-extra="' + escape(extra) + '"' : '') + '>' + text + '</button>';
        }
        function renderTaxonomy() {
            var canEdit = can(kind + '.create') || can(kind + '.update');
            var rows = records.map(function (item) {
                var parent = item.parent_name || (item.parent_id ? records.find(function (record) { return record.id === item.parent_id; })?.name : null);
                var actions = (can(kind + '.update') ? actionButton('edit-taxonomy', 'ویرایش', item.id) : '') + (can(kind + '.delete') ? actionButton('delete-taxonomy', 'حذف', item.id) : '');
                return '<tr><td>' + escape(item.name) + '</td><td dir="ltr">' + escape(item.slug) + '</td><td>' + escape(item.description || '—') + '</td><td>' + escape(parent || '—') + '</td><td>' + Number(item.posts_count || 0) + '</td><td>' + actions + '</td></tr>';
            });
            results.innerHTML = '<div class="content-list-head"><h2>' + label(kind) + 'ها</h2><span>' + Number(listMeta.total || 0) + ' مورد</span></div>' + (records.length ? '<div class="content-table-wrap"><table class="content-table"><thead><tr><th>عنوان</th><th>نامک</th><th>توضیحات</th><th>والد</th><th>مطالب مرتبط</th><th>عملیات</th></tr></thead><tbody>' + rows.join('') + '</tbody></table></div>' : '<div class="panel-card empty-state">موردی برای نمایش وجود ندارد.</div>') + pagerHtml();
            panel.querySelector('[data-content-create]').hidden = !can(kind + '.create');
            panel.querySelector('[data-content-filters]').classList.add('is-taxonomy');
            panel.querySelector('[data-content-status]').hidden = true;
            panel.querySelector('[data-content-sort]').hidden = true;
            panel.querySelector('[data-content-category-filter]').hidden = true;
            panel.querySelector('[data-content-tag-filter]').hidden = true;
            panel.querySelector('[data-content-trash]').closest('label').hidden = true;
            panel.querySelector('[data-content-bulk]').hidden = true;
        }
        function renderContent() {
            var trash = panel.querySelector('[data-content-trash]').checked;
            var rows = records.map(function (item) {
                var permission = kind === 'posts' ? 'posts.' : 'pages.';
                var controls = can(permission + 'update-own') || can(permission + 'update') || can(permission + 'update-others') ? actionButton('edit', 'ویرایش', item.id) : '';
                controls += actionButton('preview', 'پیش‌نمایش', item.id);
                if (can(permission + 'revisions-view')) controls += actionButton('history', 'تاریخچه', item.id);
                if (!trash && can(permission + 'create')) controls += actionButton('duplicate', 'تکثیر', item.id);
                if (trash && can(permission + 'restore')) controls += actionButton('restore', 'بازیابی', item.id);
                if (trash && can(permission + 'force-delete')) controls += actionButton('force-delete', 'حذف دائمی', item.id);
                if (!trash && can(permission + 'delete')) controls += actionButton('trash', 'زباله‌دان', item.id);
                var titleText = item.title || 'بدون عنوان';
                return '<tr><td><input type="checkbox" data-content-select value="' + item.id + '" aria-label="انتخاب ' + escape(titleText) + '"></td><td><strong>' + escape(titleText) + '</strong><small dir="ltr">' + escape(item.slug || '') + '</small></td><td><span class="content-status">' + escape(stateLabel(item.status)) + '</span></td><td>' + escape(item.updated_at || item.created_at || '—') + '</td><td class="content-row-actions">' + controls + '</td></tr>';
            });
            var mobile = records.map(function (item) {
                return '<article class="content-mobile-card"><header><label><input type="checkbox" data-content-select value="' + item.id + '"> انتخاب</label><span class="content-status">' + escape(stateLabel(item.status)) + '</span></header><h3>' + escape(item.title || 'بدون عنوان') + '</h3><small dir="ltr">' + escape(item.slug || '') + '</small><div class="content-row-actions">' + (rows.find(function (row) { return row.includes('value="' + item.id + '"'); }) || '').replace(/^.*?<td class="content-row-actions">/, '').replace(/<\/td><\/tr>$/, '') + '</div></article>';
            });
            results.innerHTML = '<div class="content-list-head"><h2>' + label(kind) + 'ها</h2><span>' + Number(listMeta.total || 0) + ' مورد</span></div>' + (records.length ? '<div class="content-table-wrap"><table class="content-table"><thead><tr><th><input type="checkbox" data-content-select-all aria-label="انتخاب همه این صفحه"></th><th>عنوان</th><th>وضعیت</th><th>آخرین تغییر</th><th>عملیات</th></tr></thead><tbody>' + rows.join('') + '</tbody></table></div><div class="content-mobile-list">' + mobile.join('') + '</div>' : '<div class="panel-card empty-state">موردی برای نمایش وجود ندارد.</div>') + pagerHtml();
            panel.querySelector('[data-content-create]').hidden = !can(kind + 's.create') && !can(kind + '.create');
            panel.querySelector('[data-content-filters]').classList.remove('is-taxonomy');
            panel.querySelector('[data-content-status]').hidden = false;
            panel.querySelector('[data-content-sort]').hidden = false;
            panel.querySelector('[data-content-category-filter]').hidden = kind !== 'posts' || !can('categories.view');
            panel.querySelector('[data-content-tag-filter]').hidden = kind !== 'posts' || !can('tags.view');
            panel.querySelector('[data-content-trash]').closest('label').hidden = false;
            panel.querySelector('[data-content-bulk]').hidden = trash || records.length === 0;
            panel.querySelectorAll('[data-content-bulk-action] option[value]').forEach(function (option) {
                var required = { trash: 'delete', restore: 'restore', delete_permanently: 'force-delete', publish: 'publish' }[option.value];
                var canEdit = can(kind + '.update') || can(kind + '.update-own') || can(kind + '.update-others');
                option.hidden = required ? !can(kind + '.' + required) : option.value === 'draft' ? !canEdit : false;
            });
            updateBulkCount();
        }
        function pagerHtml() {
            if (!listMeta.last_page || listMeta.last_page < 2) return '';
            return '<nav class="content-pagination" aria-label="صفحه‌بندی"><button class="mini-button" type="button" data-content-page="' + Math.max(1, listMeta.current_page - 1) + '"' + (listMeta.current_page <= 1 ? ' disabled' : '') + '>قبلی</button><span>صفحه ' + listMeta.current_page + ' از ' + listMeta.last_page + '</span><button class="mini-button" type="button" data-content-page="' + Math.min(listMeta.last_page, listMeta.current_page + 1) + '"' + (listMeta.current_page >= listMeta.last_page ? ' disabled' : '') + '>بعدی</button></nav>';
        }
        function updateBulkCount() {
            var selected = panel.querySelectorAll('[data-content-select]:checked').length;
            panel.querySelector('[data-content-selected]').textContent = selected + ' مورد انتخاب شده';
            panel.querySelector('[data-content-apply-bulk]').disabled = selected === 0;
        }
        async function load() {
            var current = ++sequence;
            setLoading();
            try {
                if (kind === 'posts' && !taxonomyLoaded) await loadTaxonomies();
                var response = await api('/' + kind + queryString());
                if (current !== sequence || !panel.isConnected) return;
                records = response.data || [];
                listMeta = response.meta || {};
                if (isTaxonomy()) renderTaxonomy(); else renderContent();
            } catch (error) { if (current === sequence) { results.innerHTML = '<div class="panel-card empty-state">' + escape(error.message) + '</div>'; } }
        }
        async function loadTaxonomies() {
            var requests = [];
            if (can('categories.view')) requests.push(api('/categories?per_page=100').then(function (response) { taxonomyOptions.categories = response.data || []; }));
            if (can('tags.view')) requests.push(api('/tags?per_page=100').then(function (response) { taxonomyOptions.tags = response.data || []; }));
            await Promise.all(requests);
            ['categories', 'tags'].forEach(function (taxonomy) {
                var name = taxonomy === 'categories' ? 'category' : 'tag';
                var listSelect = panel.querySelector('[data-content-' + name + '-filter]');
                var formSelect = form.elements.namedItem(taxonomy === 'categories' ? 'category_ids' : 'tag_ids');
                taxonomyOptions[taxonomy].forEach(function (item) {
                    var option = document.createElement('option');
                    option.value = item.id;
                    option.textContent = item.name;
                    listSelect.appendChild(option);
                    formSelect.appendChild(option.cloneNode(true));
                });
            });
            taxonomyLoaded = true;
        }
        async function loadParentOptions() {
            var select = form.elements.namedItem('parent_id');
            var options = [];
            if (kind === 'categories') {
                var categories = await api('/categories?per_page=100');
                options = categories.data || [];
            } else if (kind === 'pages') {
                if (!pageOptionsLoaded) {
                    var pages = await api('/pages?per_page=100');
                    pageOptions = pages.data || [];
                    pageOptionsLoaded = true;
                }
                options = pageOptions;
            }
            select.innerHTML = '<option value="">بدون والد</option>';
            options.forEach(function (item) {
                if (editing && Number(editing.id) === Number(item.id)) return;
                var option = document.createElement('option');
                option.value = item.id;
                option.textContent = item.title || item.name;
                select.appendChild(option);
            });
        }
        function setKind(next) {
            if (!['posts', 'pages', 'categories', 'tags'].includes(next)) return;
            var needed = next === 'posts' || next === 'pages' ? next + '.view' : next + '.view';
            if (!can(needed)) { toast('برای مشاهده این بخش مجوز ندارید.', { type: 'error', persistent: true }); return; }
            if (next !== currentRoute) {
                var dirtyForm = panel.querySelector('[data-dirty-form][data-dirty="true"]');
                if (dirtyForm) {
                    confirmAction('فرم ذخیره‌نشده است. بدون ذخیره به بخش دیگری می‌روید؟', 'تغییر بخش').then(function (confirmed) {
                        if (confirmed) { dirtyForm.dataset.dirty = 'false'; renderRoute(next, true); }
                    });
                } else renderRoute(next, true);
                return;
            }
            kind = next; page = 1;
            panel.querySelectorAll('[data-content-kind]').forEach(function (tab) { tab.classList.toggle('is-active', tab.dataset.contentKind === kind); });
            panel.querySelector('[data-content-search]').value = '';
            panel.querySelector('[data-content-status]').value = '';
            panel.querySelector('[data-content-trash]').checked = false;
            load();
        }
        function editorFingerprint() {
            var payload = payloadFromForm();
            delete payload.lock_version;
            return JSON.stringify({
                kind: kind,
                title: payload.title || '', slug: payload.slug || '', body: payload.body || '',
                body_format: payload.body_format || 'html', excerpt: payload.excerpt || '',
                seo: [payload.meta_title || '', payload.meta_description || '', payload.canonical_url || '', payload.meta_robots || '', payload.og_title || '', payload.og_description || '', payload.og_image_url || ''],
                parent_id: payload.parent_id || null, category_ids: payload.category_ids || [], tag_ids: payload.tag_ids || [],
                desired_status: form.elements.namedItem('desired_status')?.value || 'draft',
                scheduled_at: form.elements.namedItem('scheduled_at')?.value || '',
            });
        }
        function setSaveState(text) {
            var state = panel.querySelector('[data-editor-save-state]');
            if (state) state.textContent = text;
        }
        function syncEditorBody() {
            if (richEditor) form.elements.namedItem('body').value = richEditor.getHTML();
        }
        function updateEditorMetrics() {
            if (!richEditor) return;
            var text = richEditor.getText().trim();
            var words = text ? text.split(/\s+/u).filter(Boolean).length : 0;
            panel.querySelector('[data-editor-word-count]').textContent = new Intl.NumberFormat('fa-IR').format(words) + ' واژه';
            var minutes = Math.ceil(words / 200);
            panel.querySelector('[data-editor-read-time]').textContent = minutes ? 'حدود ' + new Intl.NumberFormat('fa-IR').format(minutes) + ' دقیقه مطالعه' : 'کمتر از یک دقیقه';
        }
        function updateSeoPreview() {
            var title = form.elements.namedItem('meta_title')?.value.trim() || form.elements.namedItem('title')?.value.trim() || form.elements.namedItem('name')?.value.trim() || 'عنوان محتوا';
            var description = form.elements.namedItem('meta_description')?.value.trim() || form.elements.namedItem('excerpt')?.value.trim() || 'توضیحات محتوا در نتیجه جست‌وجو نمایش داده می‌شود.';
            var titleInput = form.elements.namedItem('meta_title');
            var descriptionInput = form.elements.namedItem('meta_description');
            var titleCounter = panel.querySelector('[data-seo-title-count]');
            var descriptionCounter = panel.querySelector('[data-seo-description-count]');
            if (titleCounter) titleCounter.textContent = new Intl.NumberFormat('fa-IR').format(titleInput?.value.length || 0);
            if (descriptionCounter) descriptionCounter.textContent = new Intl.NumberFormat('fa-IR').format(descriptionInput?.value.length || 0);
            var previewTitle = panel.querySelector('[data-seo-preview-title]');
            var previewDescription = panel.querySelector('[data-seo-preview-description]');
            var previewUrl = panel.querySelector('[data-seo-preview-url]');
            if (!previewTitle || !previewDescription || !previewUrl) return;
            previewTitle.textContent = title;
            previewDescription.textContent = description;
            var explicitCanonical = form.elements.namedItem('canonical_url')?.value.trim();
            var slug = form.elements.namedItem('slug')?.value.trim() || '';
            var path = kind === 'pages' ? '/pages/' : kind === 'categories' ? '/categories/' : kind === 'tags' ? '/tags/' : '/posts/';
            previewUrl.textContent = explicitCanonical || (window.location.origin + path + encodeURIComponent(slug || 'نامک'));
        }
        function markEditorChanged() {
            syncEditorBody();
            updateEditorMetrics();
            form.dataset.dirty = 'true';
            setSaveState('تغییرات ذخیره‌نشده');
            scheduleAutosave();
        }
        function scheduleAutosave() {
            window.clearTimeout(autosaveTimer);
            if (!editorOpen || isTaxonomy() || form.elements.namedItem('desired_status').value !== 'draft') return;
            if (!form.elements.namedItem('title').value.trim() || !form.elements.namedItem('body').value.trim()) return;
            if (editorFingerprint() === lastSavedFingerprint) return;
            autosaveTimer = window.setTimeout(function () { saveDraftAutomatically(); }, 5000);
        }
        function resetForm() {
            window.clearTimeout(autosaveTimer);
            form.reset();
            form.dataset.dirty = 'false';
            editing = null;
            form.querySelector('[name="lock_version"]').value = '';
            if (richEditor) richEditor.commands.setContent('<p></p>', { emitUpdate: false });
            syncEditorBody();
            updateEditorMetrics();
            updateSeoPreview();
            lastSavedFingerprint = editorFingerprint();
            setSaveState('ذخیره‌نشده');
        }
        function setEditorTab(tab) {
            panel.querySelectorAll('[data-editor-tab]').forEach(function (button) {
                var active = button.dataset.editorTab === tab;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', String(active));
            });
            panel.querySelectorAll('[data-editor-pane]').forEach(function (pane) { pane.hidden = pane.dataset.editorPane !== tab; });
            if (tab === 'history') loadEditorHistory();
            if (tab === 'content' && richEditor) window.setTimeout(function () { richEditor.view.dispatch(richEditor.state.tr); richEditor.commands.focus('end'); }, 0);
        }
        function showEditor() {
            editorOpen = true;
            editor.hidden = false;
            panel.dataset.editorOpen = 'true';
            if (!history.state?.editorOpen) {
                historyIndex += 1;
                window.history.pushState({ ...(history.state || {}), adminRoute: currentRoute, adminIndex: historyIndex, editorOpen: true, editorKind: kind, editorId: editing ? editing.id : null }, '', window.location.href);
            }
            var firstTab = isTaxonomy() ? 'details' : 'content';
            var publishButton = panel.querySelector('[data-editor-publish]');
            publishButton.hidden = isTaxonomy() || !can(kind + '.publish');
            syncEditorToolMenus();
            panel.querySelectorAll('[data-editor-tab]').forEach(function (button) { button.hidden = isTaxonomy() ? !['details', 'seo'].includes(button.dataset.editorTab) : button.dataset.editorTab === 'history' && !can(kind + '.revisions-view'); });
            panel.querySelectorAll('[data-seo-field] input, [data-seo-field] textarea, [data-seo-field] select').forEach(function (field) { field.disabled = !can(kind + '.seo-update'); });
            panel.querySelector('[data-editor-richtext]').hidden = isTaxonomy();
            updateSeoPreview();
            setEditorTab(firstTab);
            window.scrollTo({ top: 0, behavior: 'auto' });
        }
        function hideEditor(discard, afterSave) {
            if (saveInFlight && !afterSave) { toast('ذخیره در حال انجام است؛ کمی صبر کنید.'); return; }
            if (form.dataset.dirty === 'true' && !discard) {
                confirmAction('تغییرات ذخیره‌نشده هستند. از ویرایش خارج شوید؟', 'خروج از ویرایش').then(function (confirmed) { if (confirmed) hideEditor(true); });
                return;
            }
            window.clearTimeout(autosaveTimer);
            form.dataset.dirty = 'false';
            editorOpen = false;
            if (history.state?.editorOpen) {
                window.history.back();
                return;
            }
            editor.hidden = true;
            delete panel.dataset.editorOpen;
            resetForm();
        }
        function toggleFields() {
            var category = kind === 'categories'; var tag = kind === 'tags'; var post = kind === 'posts';
            form.querySelectorAll('[data-post-only]').forEach(function (field) { field.hidden = !post; });
            form.querySelectorAll('[data-page-only]').forEach(function (field) { field.hidden = kind !== 'pages' && !category; });
            form.querySelectorAll('[data-taxonomy-only]').forEach(function (field) { field.hidden = !category && !tag; });
            form.querySelectorAll('[data-content-field]').forEach(function (field) { field.hidden = category || tag; });
            form.querySelector('[name="name"]').required = category || tag;
            form.querySelector('[name="title"]').required = !category && !tag;
            form.querySelector('[data-scheduled-at]').hidden = category || tag;
            form.querySelectorAll('[name="desired_status"] option').forEach(function (option) {
                var required = { pending_review: 'submit-review', approved: 'approve', scheduled: 'schedule', published: 'publish' }[option.value];
                option.hidden = Boolean(required && !can(kind + '.' + required) && (!editing || editing.status !== option.value));
            });
            form.elements.namedItem('scheduled_at').required = form.elements.namedItem('desired_status').value === 'scheduled';
        }
        async function openCreate() {
            if (kind === 'posts' && !taxonomyLoaded) { try { await loadTaxonomies(); } catch (error) { toastError(error); } }
            resetForm();
            if (kind === 'categories' || kind === 'pages') { try { await loadParentOptions(); } catch (error) { toastError(error); } }
            toggleFields();
            form.querySelector('[data-editor-title]').textContent = label(kind) + ' جدید';
            form.elements.namedItem('body_format').value = 'html';
            if (richEditor) richEditor.commands.setContent('<p></p>', { emitUpdate: false });
            showEditor();
        }
        async function edit(id) {
            try {
                var response = isTaxonomy() ? { data: records.find(function (item) { return Number(item.id) === Number(id); }) } : await api('/' + kind + '/' + id);
                if (!response.data) return;
                resetForm(); editing = response.data; toggleFields();
                if (kind === 'pages' || kind === 'categories') await loadParentOptions();
                Object.keys(response.data).forEach(function (key) {
                    var input = form.elements.namedItem(key);
                    if (input && input.type !== 'checkbox' && key !== 'body') input.value = response.data[key] == null ? '' : response.data[key];
                });
                if (richEditor) richEditor.commands.setContent(response.data.body || '<p></p>', { emitUpdate: false });
                form.elements.namedItem('body').value = response.data.body || '';
                if (kind === 'posts') {
                    Array.from(form.elements.namedItem('category_ids').options).forEach(function (option) { option.selected = (response.data.category_ids || []).map(Number).includes(Number(option.value)); });
                    Array.from(form.elements.namedItem('tag_ids').options).forEach(function (option) { option.selected = (response.data.tag_ids || []).map(Number).includes(Number(option.value)); });
                }
                form.elements.namedItem('desired_status').value = response.data.status || 'draft';
                if (response.data.scheduled_at) {
                    var scheduledDate = new Date(response.data.scheduled_at);
                    if (!Number.isNaN(scheduledDate.valueOf())) form.elements.namedItem('scheduled_at').value = new Date(scheduledDate.getTime() - scheduledDate.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
                }
                updateSeoPreview();
                form.elements.namedItem('scheduled_at').required = response.data.status === 'scheduled';
                form.querySelector('[data-editor-title]').textContent = 'ویرایش ' + label(kind);
                updateEditorMetrics();
                lastSavedFingerprint = editorFingerprint();
                setSaveState('ذخیره شده');
                showEditor();
            } catch (error) { toastError(error); }
        }
        function payloadFromForm() {
            syncEditorBody();
            var data = new FormData(form); var payload = {};
            ['title', 'slug', 'body', 'body_format', 'excerpt', 'change_summary', 'parent_id', 'lock_version', 'name', 'description'].forEach(function (key) { if (data.has(key) && data.get(key) !== '') payload[key] = data.get(key); });
            if (can(kind + '.seo-update')) ['meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'].forEach(function (key) { if (data.has(key)) payload[key] = data.get(key) === '' ? null : data.get(key); });
            if (payload.parent_id) payload.parent_id = Number(payload.parent_id); else if (kind === 'categories' || kind === 'pages') payload.parent_id = null;
            if (payload.lock_version) payload.lock_version = Number(payload.lock_version);
            if (kind === 'posts') {
                payload.category_ids = Array.from(form.elements.namedItem('category_ids').selectedOptions).map(function (option) { return Number(option.value); });
                payload.tag_ids = Array.from(form.elements.namedItem('tag_ids').selectedOptions).map(function (option) { return Number(option.value); });
            }
            return payload;
        }
        async function saveContent(payload) {
            var path = '/' + kind + (editing ? '/' + editing.id : '');
            var response = await api(path, { method: editing ? 'PUT' : 'POST', body: payload });
            editing = response.data;
            form.elements.namedItem('lock_version').value = response.data.lock_version || '';
            return response.data;
        }
        async function saveDraftAutomatically() {
            if (saveInFlight || !editorOpen || isTaxonomy() || form.elements.namedItem('desired_status').value !== 'draft') return;
            var fingerprint = editorFingerprint();
            if (fingerprint === lastSavedFingerprint) return;
            saveInFlight = true;
            form.dataset.saving = 'true';
            form.querySelector('[data-editor-save]').disabled = true;
            setSaveState('در حال ذخیره پیش‌نویس…');
            try {
                var payload = payloadFromForm();
                var item = await saveContent(payload);
                lastSavedFingerprint = fingerprint;
                if (editorFingerprint() === fingerprint) {
                    form.dataset.dirty = 'false';
                    setSaveState('پیش‌نویس ذخیره شد');
                } else {
                    form.dataset.dirty = 'true';
                    setSaveState('تغییرات جدید ذخیره‌نشده');
                }
                emit('content-autosaved', { kind: kind, id: item.id });
            } catch (error) {
                setSaveState('ذخیره خودکار انجام نشد');
                toastError(error);
            } finally {
                saveInFlight = false;
                form.dataset.saving = 'false';
                form.querySelector('[data-editor-save]').disabled = false;
                if (editorFingerprint() !== lastSavedFingerprint) scheduleAutosave();
            }
        }
        async function save(event) {
            event.preventDefault();
            if (saveInFlight) return;
            if (!form.reportValidity()) return;
            var submit = form.querySelector('[data-editor-save]');
            saveInFlight = true;
            form.dataset.saving = 'true';
            submit.disabled = true;
            window.clearTimeout(autosaveTimer);
            var fingerprint = editorFingerprint();
            setSaveState('در حال ذخیره…');
            try {
                var payload = payloadFromForm();
                if (isTaxonomy()) {
                    await api('/' + kind + (editing ? '/' + editing.id : ''), { method: editing ? 'PUT' : 'POST', body: payload });
                    form.dataset.dirty = 'false';
                    toast(label(kind) + ' ذخیره شد.');
                    hideEditor(true, true);
                    await load();
                    return;
                }
                var wanted = form.elements.namedItem('desired_status').value;
                if (wanted === 'scheduled') payload.scheduled_at = form.elements.namedItem('scheduled_at').value;
                var item = await saveContent(payload);
                if (wanted !== item.status) {
                    if (editing && editing.status === 'published' && item.status === 'pending_review' && wanted === 'published' && !can(kind + '.publish')) {
                        if (editorFingerprint() === fingerprint) { form.dataset.dirty = 'false'; toast('محتوا ذخیره و برای بررسی ارسال شد.'); hideEditor(true, true); await load(); return; }
                    } else {
                        var transition = { status: wanted, lock_version: item.lock_version };
                        if (wanted === 'scheduled') transition.scheduled_at = form.elements.namedItem('scheduled_at').value;
                        item = (await api('/' + kind + '/' + item.id + '/transition', { method: 'POST', body: transition })).data;
                        editing = item;
                        form.elements.namedItem('lock_version').value = item.lock_version || '';
                    }
                }
                lastSavedFingerprint = fingerprint;
                if (editorFingerprint() !== fingerprint) {
                    form.dataset.dirty = 'true';
                    setSaveState('تغییرات جدید ذخیره‌نشده');
                    toast('نسخه فعلی ذخیره شد؛ تغییرات جدید هنوز ذخیره نشده‌اند.');
                    scheduleAutosave();
                    return;
                }
                form.dataset.dirty = 'false';
                setSaveState('ذخیره شد');
                toast(label(kind) + ' ذخیره شد.');
                hideEditor(true, true);
                await load();
            } catch (error) {
                setSaveState('ذخیره انجام نشد');
                toastError(error);
            } finally {
                saveInFlight = false;
                form.dataset.saving = 'false';
                submit.disabled = false;
            }
        }
        async function loadEditorHistory() {
            var list = panel.querySelector('[data-editor-history-list]');
            if (!editing || isTaxonomy() || !can(kind + '.revisions-view')) {
                list.innerHTML = '<p>برای مشاهده تاریخچه، مورد ذخیره‌شده و مجوز مشاهده نسخه‌ها لازم است.</p>';
                return;
            }
            list.innerHTML = '<div class="content-loading"><span class="loading-spinner"></span> در حال دریافت تاریخچه…</div>';
            try {
                var response = await api('/' + kind + '/' + editing.id + '/revisions');
                if (!editorOpen || !list.isConnected) return;
                list.innerHTML = (response.data || []).map(function (revision) {
                    return '<article class="content-revision"><div><strong>نسخه ' + escape(revision.version) + '</strong><small>' + escape(revision.created_at || '') + ' — ' + escape(revision.change_summary || '') + '</small></div>' + (can(kind + '.revisions-restore') ? actionButton('restore-revision', 'بازیابی نسخه', revision.id, editing.id) : '') + '</article>';
                }).join('') || '<p>تاریخچه‌ای ثبت نشده است.</p>';
            } catch (error) { list.textContent = error.message || 'دریافت تاریخچه ممکن نشد.'; }
        }
        function assetUrl(asset) {
            return asset.url || ('/admin/media/' + encodeURIComponent(asset.id) + '/file/optimized');
        }
        function renderAssetPicker(media, galleries) {
            availableAssets = media || [];
            var publicOnly = assetDialogMode === 'featured' || assetDialogMode === 'og';
            var visible = (media || []).filter(function (item) { return !publicOnly || item.visibility === 'public'; });
            var mediaHtml = visible.map(function (item) {
                var checked = selectedAssets.some(function (asset) { return asset.id === item.id; });
                return '<label class="editor-asset-card"><input type="' + (assetDialogMode === 'image' || publicOnly ? 'radio' : 'checkbox') + '" name="editor-asset" value="' + escape(item.id) + '"' + (checked ? ' checked' : '') + '><img src="' + escape(item.thumbnail_url || assetUrl(item)) + '" alt=""><span>' + escape(item.title || item.original_name) + '</span></label>';
            }).join('');
            var galleryHtml = assetDialogMode === 'gallery' ? (galleries || []).map(function (item) {
                return '<button type="button" class="editor-gallery-card' + (selectedGallery && selectedGallery.id === item.id ? ' is-selected' : '') + '" data-editor-gallery-id="' + escape(item.id) + '"><strong>' + escape(item.title) + '</strong><small>' + new Intl.NumberFormat('fa-IR').format((item.items || []).length) + ' تصویر · ' + escape(item.display_mode === 'slider' ? 'اسلایدی' : 'شبکه‌ای') + '</small></button>';
            }).join('') : '';
            assetPicker.innerHTML = (galleryHtml ? '<section class="editor-picker-section"><h3>گالری‌های موجود</h3>' + galleryHtml + '</section>' : '') + '<section class="editor-picker-section"><h3>' + (assetDialogMode === 'gallery' ? 'تصاویر گالری جدید' : 'تصاویر کتابخانه') + '</h3>' + (mediaHtml || '<p>تصویر مجاز برای نمایش پیدا نشد.</p>') + '</section>';
            if (galleryCreate) galleryCreate.hidden = assetDialogMode !== 'gallery' || selectedAssets.length < 1 || !can('gallery.create');
        }
        async function openAssetDialog(mode) {
            if (!assetDialog || !richEditor) return;
            assetDialogMode = mode;
            selectedAssets = [];
            selectedGallery = null;
            galleryModeField.hidden = mode !== 'gallery';
            galleryCreate.hidden = true;
            panel.querySelector('[data-asset-dialog-title]').textContent = mode === 'gallery' ? 'انتخاب یا ساخت گالری' : mode === 'featured' ? 'انتخاب تصویر شاخص' : mode === 'og' ? 'انتخاب تصویر اشتراک‌گذاری' : 'انتخاب تصویر';
            assetPicker.innerHTML = '<div class="content-loading">در حال دریافت کتابخانه…</div>';
            assetDialog.showModal();
            var current = ++assetSequence;
            try {
                var requests = [api('/../media?type=image&per_page=100')];
                if (mode === 'gallery') requests.push(api('/../galleries?per_page=100'));
                var responses = await Promise.all(requests);
                if (current !== assetSequence) return;
                assetPicker._galleries = responses[1] ? responses[1].data || [] : [];
                renderAssetPicker(responses[0].data || [], assetPicker._galleries);
            } catch (error) {
                assetPicker.textContent = error.message || 'کتابخانه در دسترس نیست.';
                toastError(error);
            }
        }
        function insertSelectedImage(asset, target) {
            if (!asset) return;
            if (target === 'featured' || target === 'og') {
                form.elements.namedItem(target === 'featured' ? 'featured_media_reference' : 'og_image_url').value = assetUrl(asset);
                markEditorChanged();
            } else {
                richEditor.chain().focus().setImage({ src: assetUrl(asset), alt: asset.alt_text || asset.title || '', mediaId: asset.id }).run();
            }
            assetDialog.close();
        }
        async function createEditorGallery() {
            if (!selectedAssets.length || !can('gallery.create')) return;
            galleryCreate.disabled = true;
            try {
                var response = await api('/../galleries', { method: 'POST', body: { title: 'گالری محتوای جدید', description: '', display_mode: galleryDisplay.value, columns: 3, lightbox: true, featured_media_id: null, items: selectedAssets.map(function (asset) { return { media_id: asset.id, title: asset.title || '', description: asset.description || '', alt_text: asset.alt_text || '' }; }) } });
                var gallery = response.data;
                richEditor.chain().focus().insertCmsGallery({ galleryId: gallery.id, displayMode: gallery.display_mode || galleryDisplay.value }).run();
                assetDialog.close();
                toast('گالری ساخته و در متن درج شد.');
            } catch (error) { toastError(error); }
            finally { galleryCreate.disabled = false; }
        }
        function runEditorCommand(command) {
            if (!richEditor) return;
            var chain = richEditor.chain().focus();
            if (command === 'bold') chain.toggleBold().run();
            else if (command === 'italic') chain.toggleItalic().run();
            else if (command === 'underline') chain.toggleUnderline().run();
            else if (command === 'strike') chain.toggleStrike().run();
            else if (command === 'bullet-list') chain.toggleBulletList().run();
            else if (command === 'ordered-list') chain.toggleOrderedList().run();
            else if (command === 'blockquote') chain.toggleBlockquote().run();
            else if (command === 'code-block') chain.toggleCodeBlock().run();
            else if (command === 'align-right') chain.setTextAlign('right').run();
            else if (command === 'align-center') chain.setTextAlign('center').run();
            else if (command === 'align-left') chain.setTextAlign('left').run();
            else if (command === 'align-justify') chain.setTextAlign('justify').run();
            else if (command === 'undo') chain.undo().run();
            else if (command === 'redo') chain.redo().run();
            else if (command === 'direction-rtl' || command === 'direction-ltr') {
                var direction = command.endsWith('rtl') ? 'rtl' : 'ltr';
                panel.querySelector('[data-tiptap-root]').setAttribute('dir', direction);
                chain.updateAttributes('paragraph', { dir: direction }).updateAttributes('heading', { dir: direction }).run();
            } else if (command === 'unlink') chain.unsetLink().run();
            else if (command === 'link') {
                var href = window.prompt('نشانی پیوند را وارد کنید:');
                if (href && /^(https?:|mailto:|\/|#|\.\/)/i.test(href.trim())) chain.setLink({ href: href.trim() }).run();
                else if (href) toast('نشانی پیوند باید http، https، mailto یا مسیر نسبی باشد.', { type: 'error' });
            } else if (command === 'table') chain.insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run();
            else if (command === 'table-row') chain.addRowAfter().run();
            else if (command === 'table-column') chain.addColumnAfter().run();
            else if (command === 'table-delete') chain.deleteTable().run();
            else if (command === 'image') {
                openAssetDialog('image');
            } else if (command === 'gallery') {
                openAssetDialog('gallery');
            }
        }
        async function doAction(action, id) {
            var record = records.find(function (item) { return Number(item.id) === Number(id); });
            if (!record && action !== 'restore-revision') return;
            try {
                if (action === 'edit') return edit(id);
                if (action === 'preview') { panel.querySelector('[data-preview-text]').textContent = record.body || ''; previewDialog.showModal(); return; }
                if (action === 'history') {
                    var history = await api('/' + kind + '/' + id + '/revisions');
                    var body = panel.querySelector('[data-history-body]');
                    body.innerHTML = (history.data || []).map(function (revision) { return '<div class="content-revision"><div><strong>نسخه ' + revision.version + '</strong><small>' + escape(revision.created_at || '') + ' — ' + escape(revision.change_summary || '') + '</small></div>' + (can(kind + '.revisions-restore') ? actionButton('restore-revision', 'بازیابی نسخه', revision.id, id) : '') + '</div>'; }).join('') || '<p>تاریخچه‌ای ثبت نشده است.</p>';
                    historyDialog.showModal(); return;
                }
                if (action === 'duplicate') { await api('/' + kind + '/' + id + '/duplicate', { method: 'POST', body: {} }); toast('یک پیش‌نویس از محتوا ساخته شد.'); await load(); return; }
                var endpoint = '/' + kind + '/' + id;
                if (action === 'trash') { if (!await confirmAction('محتوا به زباله‌دان منتقل شود؟')) return; await api(endpoint, { method: 'DELETE' }); }
                if (action === 'restore') await api(endpoint + '/restore', { method: 'POST', body: {} });
                if (action === 'force-delete') { if (!await confirmAction('این مورد برای همیشه حذف شود؟')) return; await api(endpoint + '/force', { method: 'DELETE' }); }
                if (action === 'delete-taxonomy') { if (!await confirmAction('این مورد حذف شود؟ مطالب مرتبط حذف نمی‌شوند.')) return; await api('/' + kind + '/' + id, { method: 'DELETE' }); }
                if (action === 'edit-taxonomy') return edit(id);
                if (action === 'restore-revision') {
                    var revisionId = Number(id); var contentId = Number(arguments[2]);
                    var current = await api('/' + kind + '/' + contentId);
                    await api('/' + kind + '/' + contentId + '/revisions/' + revisionId + '/restore', { method: 'POST', body: { lock_version: current.data.lock_version } });
                    var restored = await api('/' + kind + '/' + contentId);
                    if (richEditor) richEditor.commands.setContent(restored.data.body || '<p></p>', { emitUpdate: false });
                    if (editorOpen && editing && Number(editing.id) === contentId) {
                        if (richEditor) richEditor.commands.setContent(restored.data.body || '<p></p>', { emitUpdate: false });
                        form.elements.namedItem('body').value = restored.data.body || '';
                        form.elements.namedItem('desired_status').value = restored.data.status || 'draft';
                        form.elements.namedItem('lock_version').value = restored.data.lock_version || '';
                        editing = restored.data;
                        updateEditorMetrics();
                        lastSavedFingerprint = editorFingerprint();
                        form.dataset.dirty = 'false';
                        setSaveState('نسخه بازیابی شد');
                        loadEditorHistory();
                    } else {
                        historyDialog.close();
                    }
                    toast('نسخه انتخاب‌شده بازیابی شد.');
                    await load();
                    return;
                }
                toast('عملیات انجام شد.'); await load();
            } catch (error) { toastError(error); }
        }
        panel.addEventListener('click', function (event) {
            var tab = event.target.closest('[data-content-kind]'); if (tab) return setKind(tab.dataset.contentKind);
            var button = event.target.closest('[data-content-action]'); if (button) return doAction(button.dataset.contentAction, button.dataset.id, button.dataset.extra);
            var pageButton = event.target.closest('[data-content-page]'); if (pageButton) { page = Number(pageButton.dataset.contentPage); return load(); }
            if (event.target.closest('[data-content-create]')) return openCreate();
            if (event.target.closest('[data-content-close]')) return hideEditor(false);
            if (event.target.closest('[data-history-close]')) historyDialog.close();
            if (event.target.closest('[data-preview-close]')) previewDialog.close();
            if (event.target.closest('[data-content-preview]')) { syncEditorBody(); panel.querySelector('[data-preview-text]').textContent = richEditor ? richEditor.getText() : form.elements.namedItem('body').value; previewDialog.showModal(); }
            var editorTab = event.target.closest('[data-editor-tab]'); if (editorTab) return setEditorTab(editorTab.dataset.editorTab);
            if (event.target.closest('[data-editor-publish]')) {
                if (saveInFlight || !can(kind + '.publish')) return;
                form.elements.namedItem('desired_status').value = 'published';
                form.elements.namedItem('scheduled_at').required = false;
                form.requestSubmit();
                return;
            }
            var mediaTarget = event.target.closest('[data-editor-pick-media]');
            if (mediaTarget) return openAssetDialog(mediaTarget.dataset.editorPickMedia);
            if (event.target.closest('[data-asset-dialog-close]')) { assetDialog.close(); return; }
            var galleryCard = event.target.closest('[data-editor-gallery-id]');
            if (galleryCard) {
                var existingGalleryId = galleryCard.dataset.editorGalleryId;
                var existingGallery = (assetPicker._galleries || []).find(function (item) { return item.id === existingGalleryId; });
                if (existingGallery) {
                    richEditor.chain().focus().insertCmsGallery({ galleryId: existingGallery.id, displayMode: existingGallery.display_mode || 'grid' }).run();
                    assetDialog.close();
                }
                return;
            }
            var editorCommand = event.target.closest('[data-editor-command]');
            if (editorCommand) {
                runEditorCommand(editorCommand.dataset.editorCommand);
                if (editorCommand.closest('.editor-overflow-menu') && editorToolsBreakpoint.matches) editorCommand.closest('.editor-overflow-menu').open = false;
                return;
            }
            if (event.target.matches('[data-content-select-all]')) panel.querySelectorAll('[data-content-select]').forEach(function (input) { input.checked = event.target.checked; });
            if (event.target.closest('[data-content-apply-bulk]')) applyBulk();
            if (event.target.matches('[data-content-select], [data-content-select-all]')) updateBulkCount();
        });
        async function applyBulk() {
            var action = panel.querySelector('[data-content-bulk-action]').value;
            var ids = Array.from(panel.querySelectorAll('[data-content-select]:checked')).map(function (input) { return Number(input.value); });
            if (!action || !ids.length) return;
            if (action === 'delete_permanently' && !await confirmAction('موارد انتخاب‌شده برای همیشه حذف شوند؟')) return;
            if (action === 'trash' && !await confirmAction('موارد انتخاب‌شده به زباله‌دان منتقل شوند؟')) return;
            var button = panel.querySelector('[data-content-apply-bulk]');
            if (button.disabled) return;
            button.disabled = true;
            try { await api('/' + kind + '/bulk', { method: 'POST', body: { action: action, ids: ids } }); toast('عملیات گروهی انجام شد.'); page = 1; await load(); }
            catch (error) { toastError(error); }
            finally { button.disabled = false; }
        }
        form.addEventListener('submit', save);
        form.addEventListener('input', function (event) {
            if (event.target.matches('[data-seo-title], [data-seo-description], [name="canonical_url"], [name="title"], [name="name"], [name="excerpt"], [name="slug"]')) updateSeoPreview();
            if (event.target.matches('input, textarea, select') && !event.target.matches('[name="body"]')) markEditorChanged();
        });
        form.addEventListener('change', function (event) {
            if (event.target.matches('[data-seo-field] input, [data-seo-field] textarea, [data-seo-field] select')) updateSeoPreview();
            if (event.target.matches('select, input[type="datetime-local"]')) markEditorChanged();
        });
        panel.querySelector('[data-editor-heading]').addEventListener('change', function () {
            if (!richEditor) return;
            var value = this.value;
            var chain = richEditor.chain().focus();
            if (value === 'paragraph') chain.setParagraph().run(); else chain.toggleHeading({ level: Number(value) }).run();
        });
        panel.querySelector('[data-editor-color]').addEventListener('input', function () { if (richEditor) richEditor.chain().focus().setColor(this.value).run(); });
        panel.querySelector('[data-editor-direction]').addEventListener('change', function () {
            panel.querySelector('[data-tiptap-root]').setAttribute('dir', this.value);
            runEditorCommand(this.value === 'rtl' ? 'direction-rtl' : 'direction-ltr');
        });
        panel.querySelector('[data-editor-toolbar]').addEventListener('pointerdown', function (event) { if (event.target.closest('button')) event.preventDefault(); });
        assetPicker.addEventListener('change', function (event) {
            if (!event.target.matches('[name="editor-asset"]')) return;
            var asset = availableAssets.find(function (item) { return item.id === event.target.value; });
            if (!asset) return;
            if (assetDialogMode === 'image' || assetDialogMode === 'featured' || assetDialogMode === 'og') {
                insertSelectedImage(asset, assetDialogMode === 'image' ? null : assetDialogMode);
                return;
            }
            if (event.target.checked) {
                if (!selectedAssets.some(function (item) { return item.id === asset.id; })) selectedAssets.push(asset);
            } else selectedAssets = selectedAssets.filter(function (item) { return item.id !== asset.id; });
            galleryCreate.hidden = selectedAssets.length < 1 || !can('gallery.create');
        });
        assetUpload.addEventListener('change', async function () {
            var file = assetUpload.files && assetUpload.files[0];
            if (!file) return;
            var data = new FormData();
            data.append('files[]', file);
            try {
                var response = await fetch('/admin/media/upload', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }, body: data });
                var payload = await response.json().catch(function () { return {}; });
                if (!response.ok) throw new Error(payload.message || 'بارگذاری تصویر انجام نشد.');
                var uploaded = (payload.results || []).filter(function (item) { return item.success && item.data; }).map(function (item) { return item.data; });
                if (!uploaded.length) throw new Error('تصویر معتبر بارگذاری نشد.');
                if (assetDialogMode === 'gallery') {
                    uploaded.forEach(function (item) { if (!selectedAssets.some(function (asset) { return asset.id === item.id; })) selectedAssets.push(item); });
                    renderAssetPicker(availableAssets.concat(uploaded), assetPicker._galleries || []);
                } else insertSelectedImage(uploaded[0], assetDialogMode === 'image' ? null : assetDialogMode);
                toast('تصویر بارگذاری شد.');
            } catch (error) { toastError(error); }
            finally { assetUpload.value = ''; }
        });
        galleryCreate.addEventListener('click', createEditorGallery);
        if (window.ModularCMSTiptap && !richEditor) {
            richEditor = window.ModularCMSTiptap.create({ element: panel.querySelector('[data-tiptap-root]'), content: '<p></p>', onUpdate: markEditorChanged });
        }
        panel.querySelector('[data-content-search]').addEventListener('input', function () { window.clearTimeout(panel._searchTimer); page = 1; panel._searchTimer = window.setTimeout(load, 250); });
        panel.querySelector('[data-content-status]').addEventListener('change', function () { page = 1; load(); });
        form.elements.namedItem('desired_status').addEventListener('change', function () { form.elements.namedItem('scheduled_at').required = this.value === 'scheduled'; });
        panel.querySelector('[data-content-sort]').addEventListener('change', function () { page = 1; load(); });
        panel.querySelector('[data-content-category-filter]').addEventListener('change', function () { page = 1; load(); });
        panel.querySelector('[data-content-tag-filter]').addEventListener('change', function () { page = 1; load(); });
        panel.querySelector('[data-content-trash]').addEventListener('change', function () { page = 1; load(); });
        panel.querySelectorAll('[data-content-kind]').forEach(function (tab) { tab.classList.toggle('is-active', tab.dataset.contentKind === kind); });
        panel.querySelector('[data-content-bulk-action]').addEventListener('change', function () { panel.querySelector('[data-content-apply-bulk]').textContent = this.value === 'delete_permanently' ? 'حذف دائمی' : 'اجرا'; });
        setActiveRouteRefresh(function () {
            if (currentRoute === initialKind && !document.querySelector('[data-dirty-form][data-dirty="true"]')) load();
        });
        load();
        if (history.state?.editorOpen && history.state.editorKind === kind) {
            window.setTimeout(function () {
                if (history.state?.editorId) edit(history.state.editorId);
                else openCreate();
            }, 0);
        }
    }

    function initializeMedia(panel) {
        if (!panel) return;
        var csrf = panel.dataset.csrf, page = 1, generation = 0, layout = 'grid', searchTimer;
        var results = panel.querySelector('[data-media-results]'), pagination = panel.querySelector('[data-media-pagination]');
        var canCreate = permissionList.indexOf('media.create') !== -1, canEdit = permissionList.indexOf('media.update') !== -1, canDelete = permissionList.indexOf('media.delete') !== -1;
        panel.querySelector('.media-upload-panel').hidden = !canCreate;
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
        var size = function (b) { var u = ['بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت'], n = Number(b || 0), i = 0; while (n >= 1024 && i < 3) { n /= 1024; i++; } return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 }).format(n) + ' ' + u[i]; };
        async function req(url, method, body) {
            var h = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf };
            if (!(body instanceof FormData)) h['Content-Type'] = 'application/json';
            var r = await fetch(url, { method: method || 'GET', credentials: 'same-origin', headers: h, body: body instanceof FormData ? body : (body ? JSON.stringify(body) : undefined) });
            var d = await r.json().catch(function () { return {}; }); if (!r.ok) throw new Error(d.message || 'درخواست انجام نشد.'); return d;
        }
        function thumb(m) { var u = m.thumbnail_url || (m.mime_type.indexOf('image/') === 0 ? '/admin/media/' + encodeURIComponent(m.id) + '/file/thumbnail' : ''); return u ? '<img class="media-thumb" src="' + esc(u) + '" alt="' + esc(m.alt_text || m.title || '') + '" loading="lazy">' : '<div class="media-file-mark">PDF</div>'; }
        function form(m) {
            if (!canEdit && !canDelete) return '';
            var disabled = canEdit ? '' : ' disabled';
            return '<form class="media-edit-form" data-media-edit="' + esc(m.id) + '"><label>عنوان<input name="title" maxlength="255" value="' + esc(m.title) + '"' + disabled + '></label><label>متن جایگزین<input name="alt_text" maxlength="500" value="' + esc(m.alt_text) + '"' + disabled + '></label><label>توضیحات<textarea name="description" maxlength="5000"' + disabled + '>' + esc(m.description) + '</textarea></label><div class="media-edit-actions"><input name="category" maxlength="100" placeholder="دسته‌بندی" value="' + esc(m.category) + '"' + disabled + '><select name="visibility"' + disabled + '><option value="public" ' + (m.visibility === 'public' ? 'selected' : '') + '>عمومی</option><option value="private" ' + (m.visibility === 'private' ? 'selected' : '') + '>خصوصی</option></select><button class="secondary-button" type="submit"' + (canEdit ? '' : ' hidden') + '>ذخیره مشخصات</button><button class="danger-button" type="button" data-media-delete="' + esc(m.id) + '"' + (canDelete ? '' : ' hidden') + '>حذف</button></div></form>';
        }
        function render(d) {
            var items = d.data || [];
            panel.querySelector('[data-media-summary]').textContent = 'فضای مصرف‌شده: ' + size(d.storage.used_bytes) + ' · حداکثر حجم هر فایل: ' + size(d.storage.max_upload_bytes) + ' · ' + new Intl.NumberFormat('fa-IR').format(d.meta.total) + ' فایل';
            var cat = panel.querySelector('[data-media-category]'), old = cat.value; cat.innerHTML = '<option value="">همه دسته‌بندی‌ها</option>' + (d.categories || []).map(function (x) { return '<option value="' + esc(x) + '">' + esc(x) + '</option>'; }).join(''); cat.value = old;
            if (!items.length) results.innerHTML = '<div class="media-empty">رسانه‌ای برای نمایش پیدا نشد.</div>';
            else if (layout === 'table') results.innerHTML = '<div class="identity-table-wrap"><table class="identity-table"><thead><tr><th>پیش‌نمایش</th><th>نام فایل</th><th>نوع و حجم</th><th>مشخصات</th></tr></thead><tbody>' + items.map(function (m) { return '<tr><td>' + thumb(m) + '</td><td>' + esc(m.original_name) + '</td><td>' + esc(m.mime_type) + '<small>' + size(m.size) + '</small></td><td><details><summary>ویرایش</summary>' + form(m) + '</details></td></tr>'; }).join('') + '</tbody></table></div>';
            else results.innerHTML = '<div class="media-grid">' + items.map(function (m) { return '<article class="media-card">' + thumb(m) + '<div class="media-card-body"><strong>' + esc(m.title || m.original_name) + '</strong><small>' + esc(m.mime_type) + ' · ' + size(m.size) + '</small>' + form(m) + '</div></article>'; }).join('') + '</div>';
            pagination.innerHTML = '<button class="secondary-button" data-media-page="' + Math.max(1, d.meta.current_page - 1) + '" ' + (d.meta.current_page <= 1 ? 'disabled' : '') + '>قبلی</button><span>صفحه ' + d.meta.current_page + ' از ' + d.meta.last_page + '</span><button class="secondary-button" data-media-page="' + Math.min(d.meta.last_page, d.meta.current_page + 1) + '" ' + (d.meta.current_page >= d.meta.last_page ? 'disabled' : '') + '>بعدی</button>';
        }
        async function load() { var id = ++generation, q = new URLSearchParams({ page: page, per_page: 24 }), text = panel.querySelector('[data-media-search]').value, type = panel.querySelector('[data-media-type]').value, category = panel.querySelector('[data-media-category]').value; if (text) q.set('q', text); if (type) q.set('type', type); if (category) q.set('category', category); results.innerHTML = '<div class="media-loading">در حال دریافت کتابخانه…</div>'; try { var d = await req('/admin/media?' + q); if (id === generation) render(d); } catch (e) { if (id === generation) { results.textContent = e.message; toast(e.message, { type: 'error', persistent: true }); } } }
        panel.querySelector('[data-media-search]').addEventListener('input', function () { clearTimeout(searchTimer); page = 1; searchTimer = setTimeout(load, 250); });
        panel.querySelector('[data-media-type]').addEventListener('change', function () { page = 1; load(); }); panel.querySelector('[data-media-category]').addEventListener('change', function () { page = 1; load(); });
        panel.querySelectorAll('[data-media-layout]').forEach(function (b) { b.addEventListener('click', function () { layout = b.dataset.mediaLayout; panel.querySelectorAll('[data-media-layout]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); load(); }); });
        panel.addEventListener('click', async function (e) { var p = e.target.closest('[data-media-page]'); if (p) { page = Number(p.dataset.mediaPage); load(); return; } var del = e.target.closest('[data-media-delete]'); if (del) { if (!await confirmAction('این رسانه حذف شود؟ رسانه‌های در حال استفاده قابل حذف نیستند.')) return; try { await req('/admin/media/' + encodeURIComponent(del.dataset.mediaDelete), 'DELETE'); toast('رسانه حذف شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } } });
        panel.addEventListener('submit', async function (e) { var f = e.target.closest('[data-media-edit]'); if (!f) return; e.preventDefault(); var b = f.querySelector('[type="submit"]'); b.disabled = true; try { await req('/admin/media/' + encodeURIComponent(f.dataset.mediaEdit), 'PUT', Object.fromEntries(new FormData(f).entries())); toast('مشخصات رسانه ذخیره شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } finally { b.disabled = false; } });
        panel.querySelector('[data-media-upload]').addEventListener('click', function () { var input = panel.querySelector('[data-media-files]'), files = input.files; if (!files.length) { toast('ابتدا فایل‌هایی برای بارگذاری انتخاب کنید.'); return; } var fd = new FormData(); Array.from(files).forEach(function (f) { fd.append('files[]', f); }); fd.append('category', panel.querySelector('[data-media-upload-category]').value); var wrap = panel.querySelector('[data-media-progress]'), bar = panel.querySelector('[data-media-progress-bar]'), val = panel.querySelector('[data-media-progress-value]'), label = panel.querySelector('[data-media-progress-label]'), button = panel.querySelector('[data-media-upload]'), xhr = new XMLHttpRequest(); wrap.hidden = false; button.disabled = true; xhr.open('POST', '/admin/media/upload'); xhr.withCredentials = true; xhr.setRequestHeader('Accept', 'application/json'); xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest'); xhr.setRequestHeader('X-CSRF-TOKEN', csrf); xhr.upload.onprogress = function (ev) { if (ev.lengthComputable) { var n = Math.round(ev.loaded * 100 / ev.total); bar.value = n; val.textContent = new Intl.NumberFormat('fa-IR').format(n) + '٪'; label.textContent = 'در حال بارگذاری فایل‌ها'; } }; xhr.onload = function () { button.disabled = false; input.value = ''; var d = {}; try { d = JSON.parse(xhr.responseText); } catch (_) {} if (xhr.status >= 200 && xhr.status < 300) { var bad = (d.results || []).filter(function (x) { return !x.success; }); toast(bad.length ? bad.length + ' فایل بارگذاری نشد.' : 'بارگذاری رسانه انجام شد.', { type: bad.length ? 'error' : 'success', persistent: bad.length > 0 }); page = 1; load(); } else toast(d.message || 'بارگذاری انجام نشد.', { type: 'error', persistent: true }); setTimeout(function () { wrap.hidden = true; }, 1200); }; xhr.onerror = function () { button.disabled = false; toast('ارتباط هنگام بارگذاری قطع شد.', { type: 'error', persistent: true }); }; xhr.send(fd); });
        setActiveRouteRefresh(function () { if (currentRoute === 'media') load(); });
        load();
    }

    function initializeComments(panel) {
        if (!panel) return;
        var csrf = panel.dataset.csrf, page = 1, generation = 0, timer;
        var results = panel.querySelector('[data-comments-results]'), pagination = panel.querySelector('[data-comments-pagination]');
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
        var req = async function (url, method, body) { var h = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }; if (body) h['Content-Type'] = 'application/json'; var r = await fetch(url, { method: method || 'GET', credentials: 'same-origin', headers: h, body: body ? JSON.stringify(body) : undefined }); var d = await r.json().catch(function () { return {}; }); if (!r.ok) throw new Error(d.message || 'درخواست انجام نشد.'); return d; };
        var status = function (v) { return ({ pending: 'در انتظار بررسی', approved: 'تأییدشده', rejected: 'ردشده', spam: 'هرزنامه' })[v] || v; };
        function render(d) {
            var rows = d.data || [];
            results.innerHTML = rows.length ? '<div class="community-table-wrap"><table class="community-table"><thead><tr><th><input type="checkbox" data-community-all aria-label="انتخاب همه"></th><th>نویسنده</th><th>دیدگاه</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>' + rows.map(function (c) { var author = c.author.type === 'guest' ? (c.author.name || 'مهمان') : c.author.type + ' #' + c.author.id; return '<tr><td><input type="checkbox" data-community-item value="' + esc(c.id) + '"></td><td><strong>' + esc(author) + '</strong><small>' + esc(c.content_type) + ' #' + esc(c.content_id) + '</small></td><td><p>' + esc(c.body) + '</p><small>' + esc(c.created_at || '') + '</small></td><td><span class="content-status">' + esc(status(c.status)) + '</span></td><td><div class="community-actions"><button class="mini-button" data-comment-decision="approved" data-id="' + esc(c.id) + '">تأیید</button><button class="mini-button" data-comment-decision="rejected" data-id="' + esc(c.id) + '">رد</button><button class="danger-button" data-comment-delete="' + esc(c.id) + '">زباله‌دان</button></div></td></tr>'; }).join('') + '</tbody></table></div>' : '<div class="panel-card empty-state">دیدگاهی برای نمایش پیدا نشد.</div>';
            pagination.innerHTML = '<button class="secondary-button" data-community-page="' + Math.max(1, d.meta.current_page - 1) + '" ' + (d.meta.current_page <= 1 ? 'disabled' : '') + '>قبلی</button><span>صفحه ' + d.meta.current_page + ' از ' + d.meta.last_page + '</span><button class="secondary-button" data-community-page="' + Math.min(d.meta.last_page, d.meta.current_page + 1) + '" ' + (d.meta.current_page >= d.meta.last_page ? 'disabled' : '') + '>بعدی</button>';
            updateSelected();
        }
        function updateSelected() { var n = panel.querySelectorAll('[data-community-item]:checked').length; panel.querySelector('[data-community-selected]').textContent = n + ' مورد'; panel.querySelector('[data-community-apply]').disabled = n === 0; }
        async function load() { var id = ++generation, q = new URLSearchParams({ page: page, per_page: 20 }), search = panel.querySelector('[data-community-search]').value.trim(), state = panel.querySelector('[data-community-status]').value; if (search) q.set('q', search); if (state) q.set('status', state); results.innerHTML = '<div class="identity-loading">در حال دریافت دیدگاه‌ها…</div>'; try { var d = await req('/admin/comments?' + q); if (id === generation) render(d); } catch (e) { if (id === generation) { results.textContent = e.message; toast(e.message, { type: 'error', persistent: true }); } } }
        panel.querySelector('[data-community-search]').addEventListener('input', function () { clearTimeout(timer); page = 1; timer = setTimeout(load, 250); });
        panel.querySelector('[data-community-status]').addEventListener('change', function () { page = 1; load(); });
        panel.addEventListener('change', function (e) { if (e.target.matches('[data-community-all]')) panel.querySelectorAll('[data-community-item]').forEach(function (x) { x.checked = e.target.checked; }); updateSelected(); });
        panel.addEventListener('click', async function (e) { var p = e.target.closest('[data-community-page]'); if (p) { page = Number(p.dataset.communityPage); load(); return; } var decision = e.target.closest('[data-comment-decision]'); if (decision) { try { await req('/admin/comments/' + encodeURIComponent(decision.dataset.id) + '/moderate', 'POST', { decision: decision.dataset.commentDecision }); toast('وضعیت دیدگاه ذخیره شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } return; } var del = e.target.closest('[data-comment-delete]'); if (del && await confirmAction('این دیدگاه به زباله‌دان منتقل شود؟')) { try { await req('/admin/comments/' + encodeURIComponent(del.dataset.commentDelete), 'DELETE'); toast('دیدگاه به زباله‌دان منتقل شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } return; } if (e.target.closest('[data-community-apply]')) { var ids = Array.from(panel.querySelectorAll('[data-community-item]:checked')).map(function (x) { return x.value; }); try { await req('/admin/comments/bulk', 'POST', { action: panel.querySelector('[data-community-action]').value, ids: ids }); toast('عملیات گروهی انجام شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } } });
        setActiveRouteRefresh(function () { if (currentRoute === 'comments') load(); });
        load();
    }

    function initializeMessages(panel) {
        if (!panel) return;
        var csrf = panel.dataset.csrf, page = 1, generation = 0, timer;
        var results = panel.querySelector('[data-messages-results]'), pagination = panel.querySelector('[data-messages-pagination]');
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
        var req = async function (url, method, body) { var h = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }; if (body) h['Content-Type'] = 'application/json'; var r = await fetch(url, { method: method || 'GET', credentials: 'same-origin', headers: h, body: body ? JSON.stringify(body) : undefined }); var d = await r.json().catch(function () { return {}; }); if (!r.ok) throw new Error(d.message || 'درخواست انجام نشد.'); return d; };
        function render(d) { var rows = d.data || []; results.innerHTML = rows.length ? '<div class="community-message-list">' + rows.map(function (m) { return '<article class="panel-card message-card"><header><div><span class="eyebrow">' + esc(m.status) + '</span><h3>' + esc(m.subject) + '</h3><small>' + esc(m.sender_name) + ' · ' + esc(m.sender_email) + '</small></div><div class="community-actions"><button class="mini-button" data-message-read="' + esc(m.id) + '">خوانده شد</button><button class="mini-button" data-message-archive="' + esc(m.id) + '">بایگانی</button></div></header><p>' + esc(m.body) + '</p><div class="message-replies">' + (m.replies || []).map(function (r) { return '<div class="message-reply"><strong>پاسخ داخلی</strong><p>' + esc(r.body) + '</p></div>'; }).join('') + '</div><form class="message-reply-form" data-message-reply="' + esc(m.id) + '"><textarea name="body" required placeholder="پاسخ داخلی…"></textarea><button class="primary-button">ثبت پاسخ</button></form></article>'; }).join('') : '<div class="panel-card empty-state">پیامی برای نمایش پیدا نشد.</div>'; pagination.innerHTML = '<button class="secondary-button" data-community-page="' + Math.max(1, d.meta.current_page - 1) + '" ' + (d.meta.current_page <= 1 ? 'disabled' : '') + '>قبلی</button><span>صفحه ' + d.meta.current_page + ' از ' + d.meta.last_page + '</span><button class="secondary-button" data-community-page="' + Math.min(d.meta.last_page, d.meta.current_page + 1) + '" ' + (d.meta.current_page >= d.meta.last_page ? 'disabled' : '') + '>بعدی</button>'; }
        async function load() { var id = ++generation, q = new URLSearchParams({ page: page, per_page: 20 }), search = panel.querySelector('[data-community-search]').value.trim(), state = panel.querySelector('[data-community-status]').value; if (search) q.set('q', search); if (state) q.set('status', state); results.innerHTML = '<div class="identity-loading">در حال دریافت پیام‌ها…</div>'; try { var d = await req('/admin/messages?' + q); if (id === generation) render(d); } catch (e) { if (id === generation) { results.textContent = e.message; toast(e.message, { type: 'error', persistent: true }); } } }
        panel.querySelector('[data-community-search]').addEventListener('input', function () { clearTimeout(timer); page = 1; timer = setTimeout(load, 250); }); panel.querySelector('[data-community-status]').addEventListener('change', function () { page = 1; load(); });
        panel.addEventListener('click', async function (e) { var p = e.target.closest('[data-community-page]'); if (p) { page = Number(p.dataset.communityPage); load(); return; } var read = e.target.closest('[data-message-read]'), archive = e.target.closest('[data-message-archive]'); if (read || archive) { try { await req('/admin/messages/' + encodeURIComponent((read || archive).dataset[read ? 'messageRead' : 'messageArchive']) + '/' + (read ? 'read' : 'archive'), 'POST', {}); toast('وضعیت پیام ذخیره شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } } });
        panel.addEventListener('submit', async function (e) { var form = e.target.closest('[data-message-reply]'); if (!form) return; e.preventDefault(); var button = form.querySelector('button'); button.disabled = true; try { await req('/admin/messages/' + encodeURIComponent(form.dataset.messageReply) + '/reply', 'POST', { body: form.elements.body.value }); toast('پاسخ داخلی ثبت شد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } finally { button.disabled = false; } });
        setActiveRouteRefresh(function () { if (currentRoute === 'messages' && !document.querySelector('[data-message-reply] textarea:focus')) load(); });
        load();
    }

    function initializeSettings(panel, route) {
        if (!panel) return;
        var csrf = panel.dataset.csrf, list = panel.querySelector('[data-settings-list]'), summary = panel.querySelector('[data-system-summary]'), generation = 0;
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
        var req = async function (url, method, body) { var h = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }; if (body) h['Content-Type'] = 'application/json'; var r = await fetch(url, { method: method || 'GET', credentials: 'same-origin', headers: h, body: body ? JSON.stringify(body) : undefined }); var d = await r.json().catch(function () { return {}; }); if (!r.ok) throw new Error(d.message || 'درخواست انجام نشد.'); return d; };
        var typeInput = function (setting) { var value = setting.is_sensitive ? '' : (setting.value == null ? '' : setting.value); if (setting.type === 'boolean') return '<select name="value"><option value="1" ' + (value ? 'selected' : '') + '>فعال</option><option value="0" ' + (!value ? 'selected' : '') + '>غیرفعال</option></select>'; var type = setting.type === 'email' ? 'email' : (setting.type === 'url' ? 'url' : 'text'); return '<input name="value" type="' + type + '" value="' + esc(value) + '" ' + (setting.is_sensitive ? 'placeholder="مقدار حساس ثبت شده است"' : '') + '>'; };
        var stateLabel = function (state) { return ({ idle: 'آماده', checking: 'در حال بررسی', update_available: 'نسخه جدید موجود است', downloading: 'در حال دریافت', verifying: 'در حال اعتبارسنجی', backup_pending: 'در انتظار پشتیبان', ready: 'آماده اجرا', applying: 'در حال اعمال', health_check: 'در حال بررسی سلامت', completed: 'تکمیل‌شده', failed: 'ناموفق', recovery_required: 'نیازمند بازیابی', rolled_back: 'بازگشت‌شده' })[state] || state; };
        function renderSummary(data) { var health = data.health || {}, version = data.version || {}; summary.innerHTML = '<strong>نسخه هسته: ' + esc(version.version || '—') + '</strong><span>سلامت: ' + esc(health.status || '—') + '</span><span>Updater: ' + esc((data.updater || {}).state ? stateLabel((data.updater || {}).state) : 'آماده') + '</span>'; }
        function renderSettings(data) { list.innerHTML = (data.settings || []).map(function (s) { return '<form class="panel-card setting-card" data-setting-key="' + esc(s.key) + '"><div><span class="eyebrow">' + esc(s.namespace) + '</span><h3>' + esc(s.key) + '</h3><p>' + esc(s.description || '') + '</p></div>' + typeInput(s) + '<button class="secondary-button">ذخیره</button></form>'; }).join('') || '<div class="panel-card empty-state">تنظیمی برای نمایش وجود ندارد.</div>'; }
        function renderModules(system) { var canManage = Boolean(system.permissions && system.permissions.can_manage_modules); list.innerHTML = '<div class="module-grid">' + (system.modules || []).map(function (m) { var health = m.health || {}; return '<article class="panel-card module-card"><div><span class="eyebrow">ماژول</span><h3>' + esc(m.name) + '</h3><p>' + esc(m.slug) + ' · ' + esc(m.version) + '</p></div><div class="module-meta"><span class="content-status">' + esc(m.status) + '</span><span class="content-status">' + esc(health.status || 'unknown') + '</span></div>' + (canManage && !m.is_core ? '<button class="secondary-button" data-module-toggle="' + esc(m.slug) + '" data-enabled="' + (m.status === 'enabled' ? '1' : '0') + '">' + (m.status === 'enabled' ? 'غیرفعال‌کردن' : 'فعال‌کردن') + '</button>' : '<small>ماژول هسته</small>') + '</article>'; }).join('') + '</div>' || '<div class="panel-card empty-state">ماژولی ثبت نشده است.</div>'; }
        function renderUpdater(data, discovery) { var u = data.updater || data, current = u.current_version || {}, execution = u.execution || {}, operations = u.operations || [], release = discovery && discovery.release; summary.innerHTML = '<strong>نسخه نصب‌شده: ' + esc(current.version || '—') + '</strong><span>وضعیت: ' + esc(stateLabel(u.state || 'idle')) + '</span><span>منبع: ' + esc((u.provider || {}).repository || 'GitHub') + '</span>'; var releaseMarkup = release ? '<article class="panel-card updater-release"><span class="eyebrow">نسخه پیشنهادی</span><h3>' + esc(release.version) + ' · ' + esc(release.tag) + '</h3><p>تاریخ انتشار: ' + esc(release.release_date || release.published_at || '—') + '</p><p>' + esc(release.changelog || 'یادداشت انتشار ثبت نشده است.') + '</p><small>تغییرات دیتابیس: ' + esc(release.database_changes || 0) + ' · Schema مقصد: ' + esc(release.target_schema_version || '—') + '</small></article>' : '<div class="panel-card empty-state">هنوز نسخه جدیدی بررسی نشده است.</div>'; var opMarkup = operations.length ? '<div class="community-message-list">' + operations.map(function (o) { return '<article class="panel-card operation-card"><strong>' + esc(stateLabel(o.status)) + '</strong><span>' + esc(o.mode) + ' · ' + esc(o.updated_at || o.created_at || '—') + '</span><small>' + (o.has_backup ? 'پشتیبان معتبر ثبت شده است.' : 'پشتیبان ثبت نشده است.') + (o.error_code ? ' خطا: ' + esc(o.error_code) : '') + '</small></article>'; }).join('') + '</div>' : '<div class="panel-card empty-state">سابقه عملیاتی ثبت نشده است.</div>'; list.innerHTML = '<div class="updater-actions"><button class="primary-button" data-updater-check type="button">بررسی نسخه جدید</button><span class="eyebrow">' + esc(execution.message || '') + '</span></div>' + releaseMarkup + '<section><h3>تاریخچه عملیات</h3>' + opMarkup + '</section>'; }
        async function load() { var id = ++generation; try { if (route === 'settings') { var settings = await req('/admin/settings'), summaryData = await req('/admin/system/summary'); if (id !== generation) return; renderSummary(summaryData); renderSettings(settings); } else if (route === 'updates') { var updater = await req('/admin/system/updater'); if (id !== generation) return; renderUpdater(updater, null); } else { var system = await req('/admin/system'); if (id !== generation) return; renderSummary(system); renderModules(system); } } catch (e) { if (id === generation) { summary.textContent = e.message; list.innerHTML = '<div class="panel-card empty-state">دریافت اطلاعات انجام نشد.</div>'; toast(e.message, { type: 'error', persistent: true }); } } }
        panel.addEventListener('click', async function (e) { var check = e.target.closest('[data-updater-check]'); if (check) { check.disabled = true; try { var data = await req('/admin/system/updater/check', 'POST', { force: true, include_prerelease: false }); renderUpdater(data, data.discovery); toast(data.discovery && data.discovery.status === 'update_available' ? 'نسخه جدید پیدا شد.' : 'نسخه سازگار جدیدی پیدا نشد.'); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } finally { check.disabled = false; } return; } var toggle = e.target.closest('[data-module-toggle]'); if (toggle) { toggle.disabled = true; try { await req('/admin/system/modules/' + encodeURIComponent(toggle.dataset.moduleToggle), 'PUT', { enabled: toggle.dataset.enabled !== '1' }); toast('وضعیت ماژول تغییر کرد.'); load(); } catch (x) { toast(x.message, { type: 'error', persistent: true }); toggle.disabled = false; } } });
        panel.addEventListener('submit', async function (e) { var form = e.target.closest('[data-setting-key]'); if (!form) return; e.preventDefault(); var button = form.querySelector('button'), value = form.elements.value.value; button.disabled = true; try { await req('/admin/settings/' + encodeURIComponent(form.dataset.settingKey), 'PUT', { value: value }); toast('تنظیم ذخیره شد.'); } catch (x) { toast(x.message, { type: 'error', persistent: true }); } finally { button.disabled = false; } });
        panel.querySelector('[data-system-refresh]').addEventListener('click', load);
        setActiveRouteRefresh(function () { if (currentRoute === route && !document.querySelector('[data-dirty-form][data-dirty="true"]')) load(); });
        load();
    }

    function startLivePolling() {
        var status = shell.querySelector('[data-live-status]');
        var feedUrl = shell.dataset.liveFeedUrl;
        var state = { cursor: readLiveCursor(), timer: null, inFlight: false, generation: 0, backoff: 0, stopped: false, lastActivity: Date.now(), noticeAt: 0 };
        var routeDomains = {
            posts: ['posts', 'categories', 'tags'], pages: ['pages', 'categories'], categories: ['categories'], tags: ['tags'],
            media: ['media', 'galleries'], galleries: ['galleries', 'media'], comments: ['comments'], messages: ['messages'],
            users: ['users', 'agents', 'access', 'tokens', 'security'], settings: ['settings', 'system'], updates: ['updates', 'system'], system: ['system'], dashboard: ['*']
        };

        function setStatus(next, label) {
            if (!status) return;
            status.dataset.state = next;
            var text = status.querySelector('span');
            if (text) text.textContent = label;
        }
        function readLiveCursor() {
            try { return Number(sessionStorage.getItem('modular-cms-live-cursor') || 0) || 0; } catch (_) { return 0; }
        }
        function saveLiveCursor(cursor) {
            try { sessionStorage.setItem('modular-cms-live-cursor', String(cursor)); } catch (_) {}
        }
        function isHidden() { return document.visibilityState === 'hidden'; }
        function schedule(delay) {
            window.clearTimeout(state.timer);
            if (state.stopped || isHidden()) return;
            var idle = Date.now() - state.lastActivity > 60000;
            var base = idle ? 30000 : 5000;
            state.timer = window.setTimeout(function () { poll(false); }, delay || base * Math.pow(2, state.backoff));
        }
        function activity() { state.lastActivity = Date.now(); }
        function relevant(domains) {
            var allowed = routeDomains[currentRoute] || [];
            return allowed.includes('*') || domains.some(function (domain) { return allowed.includes(domain); });
        }
        function hasUnsavedWork() {
            if (document.querySelector('[data-dirty-form][data-dirty="true"], [data-identity-form][data-dirty="true"]')) return true;
            var focused = document.activeElement;
            return Boolean(focused && focused.closest && focused.closest('[data-content-editor-screen], [data-message-reply]'));
        }
        function applyChanges(changes) {
            var domains = Array.from(new Set((changes || []).map(function (item) { return item.domain; })));
            if (!domains.length || !relevant(domains)) return;
            if (hasUnsavedWork()) {
                if (Date.now() - state.noticeAt > 30000) {
                    state.noticeAt = Date.now();
                    toast('اطلاعات جدید دریافت شد؛ برای حفظ پیش‌نویس فعلی، پس از ذخیره صفحه را تازه کنید.', { type: 'info' });
                }
                return;
            }
            if (currentRoute === 'dashboard') loadDashboardSummary();
            if (typeof activeRouteRefresh === 'function') activeRouteRefresh({ domains: domains });
        }
        async function poll(immediate) {
            if (state.stopped || state.inFlight || isHidden() || navigator.onLine === false) { if (navigator.onLine === false) setStatus('offline', 'بدون اتصال'); schedule(); return; }
            state.inFlight = true;
            var requestGeneration = ++state.generation;
            var url = new URL(feedUrl, window.location.href);
            url.searchParams.set('cursor', String(state.cursor));
            url.searchParams.set('limit', '50');
            try {
                var response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Admin-Live-Poll': '1' } });
                if (requestGeneration !== state.generation) return;
                if (response.status === 401 || response.status === 419) { state.stopped = true; setStatus('error', 'نشست منقضی شده'); return; }
                if (!response.ok) throw new Error('live-feed-'+response.status);
                var payload = await response.json();
                if (requestGeneration !== state.generation) return;
                var nextCursor = Number(payload.cursor || state.cursor);
                if (nextCursor >= state.cursor) { state.cursor = nextCursor; saveLiveCursor(state.cursor); }
                state.backoff = 0;
                setStatus('online', 'همگام');
                var changes = payload.changes || [];
                if (typeof payload.updater_revision === 'string') {
                    if (state.updaterRevision !== undefined && state.updaterRevision !== payload.updater_revision) changes.push({ domain: 'updates', action: 'changed' });
                    state.updaterRevision = payload.updater_revision;
                }
                applyChanges(changes);
            } catch (_) {
                state.backoff = Math.min(state.backoff + 1, 4);
                setStatus(navigator.onLine === false ? 'offline' : 'error', navigator.onLine === false ? 'بدون اتصال' : 'تلاش مجدد');
            } finally {
                state.inFlight = false;
                if (!state.stopped) schedule(immediate ? 5000 : undefined);
            }
        }
        ['pointerdown', 'keydown', 'scroll'].forEach(function (eventName) { document.addEventListener(eventName, activity, { passive: true }); });
        document.addEventListener('visibilitychange', function () { if (isHidden()) { window.clearTimeout(state.timer); setStatus('paused', 'تب غیرفعال'); } else { setStatus('connecting', 'در حال اتصال'); poll(true); } });
        window.addEventListener('online', function () { state.backoff = 0; state.stopped = false; setStatus('connecting', 'در حال اتصال'); poll(true); });
        window.addEventListener('offline', function () { setStatus('offline', 'بدون اتصال'); window.clearTimeout(state.timer); });
        setStatus(navigator.onLine === false ? 'offline' : 'connecting', navigator.onLine === false ? 'بدون اتصال' : 'در حال اتصال');
        poll(true);
    }
}());
