(function () {
    'use strict';
    var media = window.matchMedia('(prefers-color-scheme: dark)');
    var preference = 'system';
    try { preference = localStorage.getItem('modular-cms-admin-theme') || 'system'; } catch (_) { /* Storage is optional. */ }
    function apply(value) {
        preference = ['light', 'dark', 'system'].includes(value) ? value : 'system';
        var resolved = preference === 'system' ? (media.matches ? 'dark' : 'light') : preference;
        document.documentElement.dataset.adminTheme = resolved;
        document.documentElement.style.colorScheme = resolved;
        var shell = document.querySelector('[data-admin-shell]');
        if (shell) shell.dataset.theme = resolved;
        document.querySelectorAll('[data-theme-select]').forEach(function (select) { select.value = preference; });
        return resolved;
    }
    window.ModularCMSTheme = {
        apply: apply,
        preference: function () { return preference; },
        save: function (value) {
            var resolved = apply(value);
            try { localStorage.setItem('modular-cms-admin-theme', preference); } catch (_) { /* Keep this session usable. */ }
            return resolved;
        }
    };
    apply(preference);
    media.addEventListener('change', function () { if (preference === 'system') apply('system'); });
    document.addEventListener('DOMContentLoaded', function () { apply(preference); });
}());
