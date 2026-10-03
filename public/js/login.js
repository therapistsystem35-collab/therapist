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
    var loginButtonText = loginBtn ? loginBtn.querySelector('.login-button__text') : null;
    var loginButtonLoader = loginBtn ? loginBtn.querySelector('[data-submit-loader]') : null;
    var loginButtonLabel = loginBtn ? loginBtn.querySelector('[data-submit-label]') : null;
    var lockoutSeconds = loginBtn ? parseInt(loginBtn.getAttribute('data-lockout-seconds') || '0', 10) : 0;
    var lockoutBlocked = loginBtn ? loginBtn.getAttribute('data-lockout-blocked') === 'true' : false;
    var lockoutTimer = null;

    function setLoginLoading(active) {
        if (!loginBtn) {
            return;
        }

        var loginLoader = document.getElementById('tl-login-loader');

        if (active) {
            loginBtn.classList.add('is-loading');
            loginBtn.setAttribute('aria-busy', 'true');

            if (loginButtonLabel) {
                loginButtonLabel.hidden = true;
            }

            if (loginButtonLoader) {
                loginButtonLoader.hidden = false;
            }

            try {
                sessionStorage.setItem('tl-login-pending', '1');
            } catch (e) {}

            if (loginLoader) {
                loginLoader.hidden = false;
                loginLoader.classList.add('is-active');
                loginLoader.setAttribute('aria-busy', 'true');
            }

            return;
        }

        loginBtn.classList.remove('is-loading');
        loginBtn.removeAttribute('aria-busy');

        if (loginButtonLabel) {
            loginButtonLabel.hidden = false;
        }

        if (loginButtonLoader) {
            loginButtonLoader.hidden = true;
        }

        try {
            sessionStorage.removeItem('tl-login-pending');
        } catch (e) {}

        if (loginLoader) {
            loginLoader.classList.remove('is-active');
            loginLoader.setAttribute('aria-busy', 'false');
            loginLoader.hidden = true;
        }
    }

    function clearErrorStyling(input, messageEl) {
        if (input) input.classList.remove('form-input--error');
        if (messageEl) messageEl.textContent = '';
    }

    function formatCountdown(totalSeconds) {
        var seconds = Math.max(0, totalSeconds);
        var minutesPart = Math.floor(seconds / 60);
        var secondsPart = seconds % 60;

        return minutesPart + ':' + String(secondsPart).padStart(2, '0');
    }

    function syncLockoutButtonLabel() {
        if (!loginBtn || !loginButtonText) {
            return;
        }

        if (lockoutBlocked) {
            loginButtonText.textContent = loginBtn.getAttribute('data-lockout-blocked-label') || 'Contact administrator';
            return;
        }

        if (lockoutSeconds > 0) {
            loginButtonText.textContent = 'Try again in ' + formatCountdown(lockoutSeconds);
            return;
        }

        loginButtonText.textContent = loginBtn.getAttribute('data-lockout-idle-label') || 'Sign In';
    }

    function clearLockoutState() {
        lockoutSeconds = 0;
        lockoutBlocked = false;

        if (lockoutTimer) {
            window.clearInterval(lockoutTimer);
            lockoutTimer = null;
        }

        if (!loginBtn) {
            return;
        }

        loginBtn.disabled = false;
        loginBtn.setAttribute('data-lockout-active', 'false');
        loginBtn.setAttribute('data-lockout-blocked', 'false');
        loginBtn.setAttribute('data-lockout-seconds', '0');
        syncLockoutButtonLabel();
    }

    function startLockoutCountdown() {
        if (!loginBtn) {
            return;
        }

        loginBtn.disabled = true;
        syncLockoutButtonLabel();

        if (lockoutBlocked || lockoutSeconds <= 0) {
            return;
        }

        if (lockoutTimer) {
            window.clearInterval(lockoutTimer);
        }

        lockoutTimer = window.setInterval(function () {
            lockoutSeconds -= 1;
            loginBtn.setAttribute('data-lockout-seconds', String(Math.max(0, lockoutSeconds)));

            if (lockoutSeconds <= 0) {
                clearLockoutState();
                return;
            }

            syncLockoutButtonLabel();
        }, 1000);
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

                if (!lockoutBlocked && lockoutSeconds <= 0) {
                    syncLockoutButtonLabel();
                }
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
            setLoginLoading(true);
        });
    }

    window.addEventListener('pageshow', function () {
        sessionStorage.removeItem('loginSubmitting');
        if (loginBtn) {
            setLoginLoading(false);

            if (lockoutBlocked || lockoutSeconds > 0) {
                startLockoutCountdown();
                return;
            }

            loginBtn.disabled = false;
            syncLockoutButtonLabel();
        }
    });

    if (lockoutBlocked || lockoutSeconds > 0) {
        startLockoutCountdown();
    } else {
        syncLockoutButtonLabel();
    }
})();
