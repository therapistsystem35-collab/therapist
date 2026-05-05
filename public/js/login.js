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

    function setDisabledState(isDisabled) {
        if (emailInput) emailInput.disabled = isDisabled;
        if (passwordInput) passwordInput.disabled = isDisabled;
        if (passwordToggle) passwordToggle.disabled = isDisabled;
        if (loginBtn) loginBtn.disabled = isDisabled;
    }

    function formatRemaining(ms) {
        var totalSeconds = Math.max(0, Math.floor(ms / 1000));
        var minutes = Math.floor(totalSeconds / 60);
        var seconds = totalSeconds % 60;
        return minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
    }

    function initLockoutIfNeeded() {
        if (!form) return;
        var lockedUntilRaw = form.getAttribute('data-locked-until') || '';
        if (!lockedUntilRaw) return;

        var lockedUntilSeconds = parseInt(lockedUntilRaw, 10);
        if (!lockedUntilSeconds || isNaN(lockedUntilSeconds)) return;

        var lockedUntilMs = lockedUntilSeconds * 1000;

        function tick() {
            var nowMs = Date.now();
            var remainingMs = lockedUntilMs - nowMs;

            if (remainingMs > 0) {
                setDisabledState(true);
                if (loginBtn) loginBtn.classList.remove('is-loading');

                var banner = document.querySelector('.login-error');
                if (banner) {
                    banner.textContent = 'Account temporarily locked. Try again in ' + formatRemaining(remainingMs) + '.';
                }

                return true;
            }

            setDisabledState(false);
            form.removeAttribute('data-locked-until');
            return false;
        }

        // Disable immediately and keep ticking until unlock
        if (tick()) {
            var interval = setInterval(function () {
                if (!tick()) {
                    clearInterval(interval);
                }
            }, 1000);
        }
    }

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
        initLockoutIfNeeded();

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

            if (emailInput && emailInput.disabled) {
                e.preventDefault();
                return;
            }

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
        });
    }

    window.addEventListener('pageshow', function () {
        sessionStorage.removeItem('loginSubmitting');
        if (loginBtn) {
            loginBtn.disabled = false;
            loginBtn.classList.remove('is-loading');
        }
    });
})();
