(function () {
    'use strict';

    var shell = document.querySelector('[data-admin-shell]');
    if (!shell) return;

    var content = shell.querySelector('[data-admin-content]');
    var title = shell.querySelector('[data-page-title]');
    var subtitle = shell.querySelector('[data-page-subtitle]');
    var documentTitle = shell.querySelector('[data-page-document-title]');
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
            window.history.pushState({ adminRoute: route }, '', nextUrl);
        }
        scrollPositions[currentRoute] = window.scrollY;
        currentRoute = route;
        var definition = routes[route];
        title.textContent = definition.title;
        subtitle.textContent = definition.subtitle;
        documentTitle.textContent = definition.title + ' | ' + shell.dataset.cmsName;
        document.querySelectorAll('[data-admin-route]').forEach(function (link) {
            link.classList.toggle('is-active', link.dataset.adminRoute === route);
        });
        if (route === 'dashboard') {
            content.innerHTML = dashboardMarkup;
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

    window.addEventListener('popstate', function () { renderRoute(routeFromUrl(), false); });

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
        if (document.querySelector('[data-dirty-form][data-dirty="true"]')) { event.preventDefault(); event.returnValue = ''; }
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
}());
