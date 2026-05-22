/* Admin template modal — client validation + Livewire submit (subscription-plan pattern) */

(function () {
    'use strict';

    function getOverlay() {
        return document.getElementById('at-overlay');
    }

    function getClientErrorEl(formEl, inputEl) {
        if (!inputEl.id) {
            return null;
        }

        return formEl.querySelector('[data-client-error-for="' + inputEl.id + '"]');
    }

    function clearClientError(formEl, inputEl) {
        const span = getClientErrorEl(formEl, inputEl);
        if (span) {
            span.textContent = '';
            span.style.display = 'none';
        }
        inputEl.classList.remove('plan-modal__input--invalid');
    }

    function setClientError(formEl, inputEl, message) {
        const span = getClientErrorEl(formEl, inputEl);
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

        if (inputEl.type === 'radio') {
            return true;
        }

        const value = inputEl.value;
        const trimmed = value === null || value === undefined ? '' : String(value).trim();
        const label = labelFor(inputEl);

        if (inputEl.required && trimmed === '') {
            setClientError(formEl, inputEl, label + ' is required.');
            return false;
        }

        if (trimmed === '') {
            return true;
        }

        const minLen = inputEl.getAttribute('minlength');
        const maxLen = inputEl.getAttribute('maxlength');
        if (minLen && trimmed.length < parseInt(minLen, 10)) {
            setClientError(formEl, inputEl, label + ' must be at least ' + minLen + ' characters.');
            return false;
        }
        if (maxLen && trimmed.length > parseInt(maxLen, 10)) {
            setClientError(formEl, inputEl, label + ' must be at most ' + maxLen + ' characters.');
            return false;
        }

        if (inputEl.tagName === 'SELECT' && inputEl.required && trimmed === '') {
            setClientError(formEl, inputEl, label + ' is required.');
            return false;
        }

        return true;
    }

    function validateOwnerRadios(formEl) {
        const span = formEl.querySelector('[data-client-error-for="at-owner-type"]');
        const checked = formEl.querySelector('input[name="owner_type"]:checked');
        if (!checked) {
            if (span) {
                span.textContent = 'Assigned to is required.';
                span.style.display = '';
            }
            return false;
        }
        if (span) {
            span.textContent = '';
            span.style.display = 'none';
        }
        return true;
    }

    function validateTherapistWhenNeeded(formEl) {
        const owner = formEl.querySelector('input[name="owner_type"]:checked');
        const select = formEl.querySelector('#at-therapist');
        if (!select) {
            return true;
        }
        if (!owner || owner.value !== 'therapist') {
            clearClientError(formEl, select);
            return true;
        }
        select.required = true;
        return validateInput(formEl, select);
    }

    function showToast(message) {
        let host = document.getElementById('template-modal-toast-host');
        if (!host) {
            host = document.createElement('div');
            host.id = 'template-modal-toast-host';
            host.className = 'plan-toast__host';
            document.body.appendChild(host);
        }
        const toast = document.createElement('div');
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
        let el = formEl;
        while (el && el !== document.body) {
            if (el.hasAttribute && el.hasAttribute('wire:id')) {
                return el;
            }
            el = el.parentElement;
        }
        return null;
    }

    window.setTemplateModalBusy = function (busy) {
        const overlay = getOverlay();
        if (!overlay) {
            return;
        }

        overlay.classList.toggle('plan-modal__overlay--busy', !!busy);

        overlay.querySelectorAll('button, input, select, textarea').forEach(function (el) {
            if (busy) {
                el.dataset.templateBusyLock = el.disabled ? '1' : '0';
                el.disabled = true;
            } else if (el.dataset.templateBusyLock !== undefined) {
                el.disabled = el.dataset.templateBusyLock === '1';
                delete el.dataset.templateBusyLock;
            }
        });

        const submitBtn = document.getElementById('at-submit');
        if (submitBtn) {
            const label = submitBtn.querySelector('[data-submit-label]');
            const loading = submitBtn.querySelector('[data-submit-loading]');
            if (label) {
                label.hidden = !!busy;
            }
            if (loading) {
                loading.hidden = !busy;
            }
        }
    };

    window.templateModalSyncOwnerUi = function () {
        const formEl = document.getElementById('at-form');
        if (!formEl) {
            return;
        }

        const owner = formEl.querySelector('input[name="owner_type"]:checked');
        const therapistWrap = formEl.querySelector('[data-at-therapist-wrap]');
        const isDefaultInput = formEl.querySelector('#at-is-default');
        const therapistSelect = formEl.querySelector('#at-therapist');

        const isAdmin = owner && owner.value === 'admin';

        if (therapistWrap) {
            therapistWrap.style.display = isAdmin ? 'none' : '';
        }
        if (therapistSelect) {
            therapistSelect.required = !isAdmin;
            if (isAdmin) {
                therapistSelect.value = '';
            }
        }
        if (isDefaultInput) {
            isDefaultInput.value = isAdmin ? 'Yes (platform default)' : 'No (therapist-owned)';
        }
    };

    function bindOwnerRadios() {
        const formEl = document.getElementById('at-form');
        if (!formEl || formEl.dataset.ownerUiBound === '1') {
            return;
        }
        formEl.dataset.ownerUiBound = '1';

        formEl.querySelectorAll('input[name="owner_type"]').forEach(function (radio) {
            radio.addEventListener('change', window.templateModalSyncOwnerUi);
        });

        window.templateModalSyncOwnerUi();
    }

    window.adminTemplatesValidateForm = function (formEl) {
        if (typeof formEl === 'string') {
            formEl = document.getElementById(formEl);
        }
        if (!formEl) {
            return false;
        }

        let failures = 0;
        let firstInvalid = null;

        if (!validateOwnerRadios(formEl)) {
            failures++;
        }

        if (!validateTherapistWhenNeeded(formEl)) {
            failures++;
            const select = formEl.querySelector('#at-therapist');
            if (select && !firstInvalid) {
                firstInvalid = select;
            }
        }

        const inputs = formEl.querySelectorAll('[data-validate="true"]');
        for (let i = 0; i < inputs.length; i++) {
            const input = inputs[i];
            if (input.type === 'radio') {
                continue;
            }
            if (input.id === 'at-therapist') {
                continue;
            }
            const ok = validateInput(formEl, input);
            if (!ok) {
                failures++;
                if (!firstInvalid) {
                    firstInvalid = input;
                }
            }
        }

        if (failures > 0) {
            if (firstInvalid && typeof firstInvalid.focus === 'function') {
                try {
                    firstInvalid.focus({ preventScroll: false });
                } catch (e) {
                    firstInvalid.focus();
                }
            }
            const noun = failures === 1 ? 'field' : 'fields';
            showToast('Please fix ' + failures + ' ' + noun + ' before submitting.');
            return false;
        }

        return true;
    };

    window.adminTemplatesSubmitForm = function (event, formEl, methodName) {
        if (event && typeof event.preventDefault === 'function') {
            event.preventDefault();
        }
        if (!formEl) {
            return false;
        }

        if (!window.adminTemplatesValidateForm(formEl)) {
            return false;
        }

        const root = findLivewireRoot(formEl);
        if (!root || !window.Livewire) {
            showToast('Page is still loading. Please try again.');
            return false;
        }

        const wireId = root.getAttribute('wire:id');
        const component = window.Livewire.find(wireId);
        if (!component) {
            showToast('Page is still loading. Please try again.');
            return false;
        }

        window.setTemplateModalBusy(true);
        component.call(methodName);

        return false;
    };

    function bindLiveValidation() {
        const formEl = document.getElementById('at-form');
        if (!formEl) {
            return;
        }

        formEl.querySelectorAll('[data-validate="true"]').forEach(function (input) {
            if (input.dataset.templateValidationBound === '1') {
                return;
            }
            input.dataset.templateValidationBound = '1';

            input.addEventListener('blur', function () {
                if (input.type === 'radio') {
                    return;
                }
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

        bindOwnerRadios();
    }

    document.addEventListener('DOMContentLoaded', bindLiveValidation);
    document.addEventListener('livewire:navigated', bindLiveValidation);
    document.addEventListener('livewire:updated', bindLiveValidation);

    window.addEventListener('template-create-failed', function () {
        window.setTemplateModalBusy(false);
    });
})();
