(function () {
    'use strict';

    var FIELD_CONFIG = {
        name: {
            required: true,
            validate: function (value, field, i18n) {
                if (value.length < 2) {
                    return i18n.nameMin || 'Enter at least 2 characters for the name.';
                }

                return '';
            },
        },
        email: {
            required: true,
            validate: function (value, field, i18n) {
                if (value.length === 0) {
                    return i18n.emailRequired || 'Enter an email address so we can reply.';
                }

                if (field.validity.typeMismatch) {
                    return i18n.emailInvalid || 'Enter a valid email address.';
                }

                return '';
            },
        },
        phone: {
            required: false,
            validate: function (value, field, i18n) {
                if (value.length > 0 && value.length < 7) {
                    return i18n.phoneMin || 'If you include a phone number, use at least 7 digits.';
                }

                return '';
            },
        },
        enquiry_type: {
            required: true,
            validate: function (value, field, i18n) {
                if (value.length === 0) {
                    return i18n.enquiryTypeRequired || 'Choose the enquiry type that best matches your message.';
                }

                return '';
            },
        },
        subject: {
            required: true,
            validate: function (value, field, i18n) {
                if (value.length < 3) {
                    return i18n.subjectMin || 'Enter a subject with at least 3 characters.';
                }

                return '';
            },
        },
        message: {
            required: true,
            validate: function (value, field, i18n) {
                if (value.length < 20) {
                    return i18n.messageMin || 'Add a bit more detail so your message reaches 20 characters.';
                }

                return '';
            },
        },
    };

    function focusFeedback() {
        var summary = document.querySelector('[data-validation-summary]');
        var feedback = document.querySelector('[data-contact-feedback]');
        var target = summary || feedback;

        if (target) {
            target.focus({ preventScroll: false });
        }
    }

    function enableSubmit(form, i18n) {
        var button = form.querySelector('[data-contact-submit]');
        var label = form.querySelector('[data-submit-label]');
        var spinner = form.querySelector('[data-submit-loader]');

        if (button) {
            button.disabled = false;
            button.removeAttribute('aria-disabled');
        }

        if (label) {
            label.textContent = i18n.submitLabel || 'Send message';
        }

        if (spinner) {
            spinner.hidden = true;
        }
    }

    function trimValue(field) {
        return field.value.trim();
    }

    function getFieldElements(form, name) {
        var field = form.querySelector('[name="' + name + '"]');
        if (!field) return null;

        return {
            field: field,
            wrapper: field.closest('.tl-contact-field'),
            feedback: form.querySelector('[data-field-feedback="' + name + '"]'),
        };
    }

    function setFieldState(parts, state, message) {
        if (!parts) return;

        if (parts.wrapper) {
            if (state) {
                parts.wrapper.setAttribute('data-field-state', state);
            } else {
                parts.wrapper.removeAttribute('data-field-state');
            }
        }

        if (parts.feedback) {
            parts.feedback.textContent = message || '';
        }

        if (state === 'invalid') {
            parts.field.setAttribute('aria-invalid', 'true');
        } else {
            parts.field.removeAttribute('aria-invalid');
        }
    }

    function validateField(form, name, options, i18n) {
        var parts = getFieldElements(form, name);
        var config = FIELD_CONFIG[name];
        var value;
        var message;
        var existingMessage;

        if (!parts || !config) return true;

        value = trimValue(parts.field);
        existingMessage = parts.feedback ? parts.feedback.textContent.trim() : '';

        if (options.initial) {
            if (existingMessage !== '') {
                setFieldState(parts, 'invalid', existingMessage);
                return false;
            }

            if (value.length === 0) {
                setFieldState(parts, '', '');
                return true;
            }
        }

        if (!options.initial && value.length === 0 && !config.required) {
            setFieldState(parts, '', '');
            return true;
        }

        message = config.validate(value, parts.field, i18n);

        if (message) {
            setFieldState(parts, 'invalid', message);
            return false;
        }

        if (value.length === 0) {
            setFieldState(parts, '', '');
            return true;
        }

        setFieldState(parts, 'valid', i18n.fieldValid || 'Looks good.');
        return true;
    }

    function validateAll(form, options, i18n) {
        var isValid = true;

        Object.keys(FIELD_CONFIG).forEach(function (name) {
            if (!validateField(form, name, options, i18n)) {
                isValid = false;
            }
        });

        return isValid;
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('[data-contact-form]');
        var i18n = window.TL_I18N || {};

        focusFeedback();

        if (!form) return;

        validateAll(form, { initial: true }, i18n);

        Object.keys(FIELD_CONFIG).forEach(function (name) {
            var parts = getFieldElements(form, name);

            if (!parts) return;

            parts.field.addEventListener('blur', function () {
                validateField(form, name, { initial: false }, i18n);
            });

            parts.field.addEventListener('input', function () {
                validateField(form, name, { initial: false }, i18n);
            });

            if (parts.field.tagName === 'SELECT') {
                parts.field.addEventListener('change', function () {
                    validateField(form, name, { initial: false }, i18n);
                });
            }
        });

        form.addEventListener('submit', function () {
            var button = form.querySelector('[data-contact-submit]');
            var label = form.querySelector('[data-submit-label]');
            var spinner = form.querySelector('[data-submit-loader]');

            if (!validateAll(form, { initial: false }, i18n) || !form.checkValidity()) {
                form.reportValidity();
                return;
            }

            if (button) {
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
            }

            if (label) {
                label.textContent = i18n.submitting || 'Sending…';
            }

            if (spinner) {
                spinner.hidden = false;
            }
        });

        window.addEventListener('pageshow', function () {
            enableSubmit(form, i18n);
        });
    });
})();
