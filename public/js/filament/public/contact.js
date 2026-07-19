(function () {
    'use strict';

    function focusFeedback() {
        var summary = document.querySelector('[data-validation-summary]');
        var feedback = document.querySelector('[data-contact-feedback]');
        var target = summary || feedback;

        if (target) {
            target.focus({ preventScroll: false });
        }
    }

    function enableSubmit(form) {
        var button = form.querySelector('[data-contact-submit]');
        var label = form.querySelector('[data-submit-label]');

        if (button) {
            button.disabled = false;
            button.removeAttribute('aria-disabled');
        }

        if (label) {
            label.textContent = 'Send message';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('[data-contact-form]');

        focusFeedback();

        if (!form) return;

        form.addEventListener('submit', function () {
            var button = form.querySelector('[data-contact-submit]');
            var label = form.querySelector('[data-submit-label]');

            if (button) {
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
            }

            if (label) {
                label.textContent = 'Sending…';
            }
        });

        window.addEventListener('pageshow', function () {
            enableSubmit(form);
        });
    });
})();
