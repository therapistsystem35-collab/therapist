/**
 * TheraLink — Login page with double-submit protection.
 * - Uses sessionStorage + button state to instantly block duplicate submissions
 * - Clears error styling on input
 * - Password show/hide toggle
 */
(function () {
    'use strict';

    // Collect device signals for fingerprinting
    var tzInput = document.getElementById('deviceTimezone');
    var screenInput = document.getElementById('deviceScreenResolution');
    if (tzInput) {
        try { tzInput.value = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch(e) {}
    }
    if (screenInput) {
        screenInput.value = screen.width + 'x' + screen.height;
    }

    var form = document.getElementById('loginForm');
    var loginBtn = document.getElementById('loginBtn');
    var emailInput = document.getElementById('email');
    var passwordInput = document.getElementById('password');
    var passwordToggle = document.getElementById('passwordToggle');
    var emailError = document.getElementById('emailError');
    var passwordError = document.getElementById('passwordError');
    var loginSubmitCount = 0;

    function clearErrorStyling(input, messageEl) {
        if (input) input.classList.remove('form-input--error');
        if (messageEl) messageEl.textContent = '';
    }

    if (passwordToggle && passwordInput) {
        passwordToggle.addEventListener('click', function () {
            var isPassword = passwordInput.type === 'password';
            passwordInput.type = isPassword ? 'text' : 'password';
            passwordToggle.classList.toggle('is-visible', isPassword);
            passwordToggle.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            passwordToggle.setAttribute('title', isPassword ? 'Hide password' : 'Show password');
        });
    }

    if (form) {
        if (emailInput && emailError) {
            emailInput.addEventListener('input', function () {
                clearErrorStyling(emailInput, emailError);
            });
        }
        if (passwordInput && passwordError) {
            passwordInput.addEventListener('input', function () {
                clearErrorStyling(passwordInput, passwordError);
            });
        }
        form.addEventListener('submit', function (e) {
            if (!loginBtn) return;

            if (sessionStorage.getItem('loginSubmitting') === '1') {
                e.preventDefault();
                return;
            }

            if (loginBtn.disabled) {
                e.preventDefault();
                return;
            }

            sessionStorage.setItem('loginSubmitting', '1');
            loginBtn.disabled = true;
            loginBtn.classList.add('is-loading');
            loginBtn.setAttribute('aria-busy', 'true');
        });
    }

    window.addEventListener('pageshow', function () {
        sessionStorage.removeItem('loginSubmitting');
        if (loginBtn) {
            loginBtn.disabled = false;
            loginBtn.classList.remove('is-loading');
            loginBtn.removeAttribute('aria-busy');
        }
    });
})();
