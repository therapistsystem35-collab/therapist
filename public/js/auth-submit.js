/**
 * TheraLink — shared submit loading for public auth forms.
 * Targets forms with [data-auth-submit]. Pair with data-submit-label / data-submit-loader in the button.
 */
(function () {
    'use strict';

    function resetButton(form, button) {
        var label = button.querySelector('[data-submit-label]');
        var loader = button.querySelector('[data-submit-loader]');
        var storageKey = form.getAttribute('data-auth-submit-key');

        button.disabled = false;
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');

        if (storageKey) {
            sessionStorage.removeItem(storageKey);
        }

        if (label) {
            label.hidden = false;
        }

        if (loader) {
            loader.hidden = true;
        }
    }

    function initForm(form) {
        var button = form.querySelector('[data-auth-submit-button]') || form.querySelector('[type="submit"]');

        if (!button) {
            return;
        }

        form.addEventListener('submit', function (event) {
            var label = button.querySelector('[data-submit-label]');
            var loader = button.querySelector('[data-submit-loader]');
            var storageKey = form.getAttribute('data-auth-submit-key');

            if (button.disabled) {
                event.preventDefault();
                return;
            }

            if (storageKey && sessionStorage.getItem(storageKey) === '1') {
                event.preventDefault();
                return;
            }

            if (storageKey) {
                sessionStorage.setItem(storageKey, '1');
            }

            button.disabled = true;
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');

            if (label) {
                label.hidden = true;
            }

            if (loader) {
                loader.hidden = false;
            }
        });

        window.addEventListener('pageshow', function () {
            resetButton(form, button);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-auth-submit]').forEach(initForm);
    });
})();
