/**
 * thera-link — Login form (frontend-only)
 * Prevents submit, validates empty fields, shows inline errors.
 * No API calls, no authentication logic.
 */
(function () {
    'use strict';

    var form = document.getElementById('loginForm');
    var emailInput = document.getElementById('email');
    var passwordInput = document.getElementById('password');
    var emailError = document.getElementById('emailError');
    var passwordError = document.getElementById('passwordError');

    function clearError(input, messageEl) {
        input.classList.remove('form-input--error');
        messageEl.textContent = '';
    }

    function showError(input, messageEl, message) {
        input.classList.add('form-input--error');
        messageEl.textContent = message;
    }

    function validate() {
        var valid = true;
        var emailVal = (emailInput.value || '').trim();
        var passwordVal = (passwordInput.value || '').trim();

        clearError(emailInput, emailError);
        clearError(passwordInput, passwordError);

        if (!emailVal) {
            showError(emailInput, emailError, 'Email is required.');
            valid = false;
        }

        if (!passwordVal) {
            showError(passwordInput, passwordError, 'Password is required.');
            valid = false;
        }

        return valid;
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            validate();
        });

        emailInput.addEventListener('input', function () {
            clearError(emailInput, emailError);
        });

        passwordInput.addEventListener('input', function () {
            clearError(passwordInput, passwordError);
        });
    }
})();
