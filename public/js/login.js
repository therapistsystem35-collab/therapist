/**
 * TheraLink — Login page (UI-only, does NOT block form submission)
 * - Clears error styling on input
 * - Button loading animation (visual only)
 * - Password show/hide toggle
 */
(function () {
    'use strict';

    var form = document.getElementById('loginForm');
    var loginBtn = document.getElementById('loginBtn');
    var emailInput = document.getElementById('email');
    var passwordInput = document.getElementById('password');
    var passwordToggle = document.getElementById('passwordToggle');
    var emailError = document.getElementById('emailError');
    var passwordError = document.getElementById('passwordError');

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
        form.addEventListener('submit', function () {
            if (loginBtn) loginBtn.classList.add('is-loading');
        });
    }
})();
