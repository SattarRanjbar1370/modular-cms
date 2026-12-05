(function () {
    'use strict';

    var loginForm = document.querySelector('[data-login-form]');
    if (!loginForm) return;
    var twoFactorForm = document.querySelector('[data-two-factor-form]');
    var loginMessage = document.querySelector('[data-login-message]');
    var twoFactorMessage = document.querySelector('[data-two-factor-message]');
    var submitButton = document.querySelector('[data-login-submit]');
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    function showMessage(element, message) {
        element.textContent = message;
        element.hidden = !message;
    }

    async function request(path, payload) {
        var response = await fetch(path, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload)
        });
        var data = await response.json().catch(function () { return {}; });
        if (!response.ok) throw new Error(data.message || 'ورود انجام نشد. اطلاعات حساب را بررسی کنید.');
        return { response: response, data: data };
    }

    loginForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        showMessage(loginMessage, '');
        submitButton.disabled = true;
        try {
            var result = await request('/auth/login', {
                email: loginForm.email.value,
                password: loginForm.password.value,
                remember: loginForm.remember.checked
            });
            if (result.data.requires_two_factor) {
                twoFactorForm.hidden = false;
                loginForm.hidden = true;
                twoFactorForm.code.focus();
            } else {
                window.location.replace('/admin');
            }
        } catch (error) {
            showMessage(loginMessage, error.message);
            submitButton.disabled = false;
        }
    });

    twoFactorForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        showMessage(twoFactorMessage, '');
        var button = twoFactorForm.querySelector('button');
        button.disabled = true;
        try {
            await request('/auth/2fa/verify', { code: twoFactorForm.code.value });
            window.location.replace('/admin');
        } catch (error) {
            showMessage(twoFactorMessage, error.message);
            button.disabled = false;
        }
    });
}());
