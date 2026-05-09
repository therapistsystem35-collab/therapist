/* ============================================================
 * Subscription plan modal — client-side validator + toast
 * Used by both Add Plan and Edit Plan modals.
 * ============================================================ */

(function () {
    'use strict';

    function getClientErrorEl(formEl, inputEl) {
        if (!inputEl.id) return null;
        return formEl.querySelector('[data-client-error-for="' + inputEl.id + '"]');
    }

    function clearClientError(formEl, inputEl) {
        var span = getClientErrorEl(formEl, inputEl);
        if (span) {
            span.textContent = '';
            span.style.display = 'none';
        }
        inputEl.classList.remove('plan-modal__input--invalid');
    }

    function setClientError(formEl, inputEl, message) {
        var span = getClientErrorEl(formEl, inputEl);
        if (span) {
            span.textContent = message;
            span.style.display = '';
        }
        inputEl.classList.add('plan-modal__input--invalid');
    }

    function labelFor(inputEl) {
        return inputEl.getAttribute('data-label') || inputEl.name || 'This field';
    }

    function validateInput(formEl, inputEl) {
        clearClientError(formEl, inputEl);

        var value = inputEl.value;
        var trimmed = (value === null || value === undefined) ? '' : String(value).trim();
        var label = labelFor(inputEl);

        if (inputEl.required && trimmed === '') {
            setClientError(formEl, inputEl, label + ' is required.');
            return false;
        }

        if (trimmed === '') {
            return true;
        }

        var minLen = inputEl.getAttribute('minlength');
        var maxLen = inputEl.getAttribute('maxlength');
        if (minLen && trimmed.length < parseInt(minLen, 10)) {
            setClientError(formEl, inputEl, label + ' must be at least ' + minLen + ' characters.');
            return false;
        }
        if (maxLen && trimmed.length > parseInt(maxLen, 10)) {
            setClientError(formEl, inputEl, label + ' must be at most ' + maxLen + ' characters.');
            return false;
        }

        if (inputEl.type === 'number') {
            var num = parseFloat(trimmed);
            if (isNaN(num)) {
                setClientError(formEl, inputEl, label + ' must be a number.');
                return false;
            }
            var min = inputEl.getAttribute('min');
            var max = inputEl.getAttribute('max');
            var lt = inputEl.getAttribute('data-lt');
            var integerOnly = inputEl.getAttribute('data-integer') === 'true';

            if (integerOnly && !Number.isInteger(num)) {
                setClientError(formEl, inputEl, label + ' must be a whole number.');
                return false;
            }
            if (min !== null && min !== '' && num < parseFloat(min)) {
                setClientError(formEl, inputEl, label + ' cannot be less than ' + min + '.');
                return false;
            }
            if (max !== null && max !== '' && num > parseFloat(max)) {
                setClientError(formEl, inputEl, label + ' cannot exceed ' + max + '.');
                return false;
            }
            if (lt !== null && lt !== '' && num >= parseFloat(lt)) {
                setClientError(formEl, inputEl, label + ' must be less than ' + lt + '.');
                return false;
            }
        }

        if (inputEl.tagName === 'SELECT' && inputEl.required && trimmed === '') {
            setClientError(formEl, inputEl, label + ' is required.');
            return false;
        }

        return true;
    }

    function showToast(message) {
        var host = document.getElementById('plan-modal-toast-host');
        if (!host) {
            host = document.createElement('div');
            host.id = 'plan-modal-toast-host';
            host.className = 'plan-toast__host';
            document.body.appendChild(host);
        }
        var toast = document.createElement('div');
        toast.className = 'plan-toast plan-toast--danger';
        toast.setAttribute('role', 'alert');
        toast.textContent = message;
        host.appendChild(toast);

        setTimeout(function () { toast.classList.add('plan-toast--visible'); }, 10);
        setTimeout(function () {
            toast.classList.remove('plan-toast--visible');
            setTimeout(function () { toast.remove(); }, 250);
        }, 3500);
    }

    function findLivewireRoot(formEl) {
        var el = formEl;
        while (el && el !== document.body) {
            if (el.hasAttribute && el.hasAttribute('wire:id')) return el;
            el = el.parentElement;
        }
        return null;
    }

    function callLivewireMethod(formEl, methodName) {
        var root = findLivewireRoot(formEl);
        if (!root || !window.Livewire) return false;
        var wireId = root.getAttribute('wire:id');
        var component = window.Livewire.find(wireId);
        if (!component) return false;
        component.call(methodName);
        return true;
    }

    window.subscriptionPlansValidatePlanForm = function (formEl) {
        if (typeof formEl === 'string') formEl = document.getElementById(formEl);
        if (!formEl) return false;

        var inputs = formEl.querySelectorAll('[data-validate="true"]');
        var firstInvalid = null;
        var failures = 0;

        for (var i = 0; i < inputs.length; i++) {
            var ok = validateInput(formEl, inputs[i]);
            if (!ok) {
                failures++;
                if (!firstInvalid) firstInvalid = inputs[i];
            }
        }

        if (failures > 0) {
            if (firstInvalid && typeof firstInvalid.focus === 'function') {
                try { firstInvalid.focus({ preventScroll: false }); } catch (e) { firstInvalid.focus(); }
            }
            var noun = failures === 1 ? 'field' : 'fields';
            showToast('Please fix ' + failures + ' ' + noun + ' before submitting.');
            return false;
        }

        return true;
    };

    window.subscriptionPlansSubmitForm = function (event, formEl, methodName) {
        if (event && typeof event.preventDefault === 'function') event.preventDefault();
        if (!formEl) return false;

        if (!window.subscriptionPlansValidatePlanForm(formEl)) {
            return false;
        }

        callLivewireMethod(formEl, methodName);
        return false;
    };

    function bindLiveValidation() {
        document.querySelectorAll('[data-validate="true"]').forEach(function (input) {
            if (input.dataset.planValidationBound === '1') return;
            input.dataset.planValidationBound = '1';

            var formEl = input.closest('form');
            if (!formEl) return;

            input.addEventListener('blur', function () {
                if (input.value !== '' || input.required) {
                    validateInput(formEl, input);
                }
            });
            input.addEventListener('input', function () {
                if (input.classList.contains('plan-modal__input--invalid')) {
                    validateInput(formEl, input);
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', bindLiveValidation);
    document.addEventListener('livewire:navigated', bindLiveValidation);
    document.addEventListener('livewire:updated', bindLiveValidation);
})();
