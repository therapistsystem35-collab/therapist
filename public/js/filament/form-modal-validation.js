/**
 * TheraLink client-side form validation for modal forms (used with Alpine.js).
 */
(function () {
    'use strict';

    function isEmpty(value) {
        return value === null || value === undefined || String(value).trim() === '';
    }

    function validateValue(value, rule, messages) {
        const errors = [];
        const str = value === null || value === undefined ? '' : String(value).trim();
        const raw = value === null || value === undefined ? '' : String(value);

        if (rule.required && isEmpty(value)) {
            errors.push(messages.required || 'This field is required.');
            return errors;
        }

        if (!rule.required && isEmpty(value)) {
            return errors;
        }

        if (rule.maxLength !== undefined && raw.length > rule.maxLength) {
            errors.push(
                messages.maxLength ||
                    `Must not exceed ${rule.maxLength} characters.`,
            );
        }

        if (rule.minLength !== undefined && str.length < rule.minLength) {
            errors.push(
                messages.minLength ||
                    `Must be at least ${rule.minLength} characters.`,
            );
        }

        if (rule.pattern && !rule.pattern.test(str)) {
            errors.push(messages.pattern || 'Invalid format.');
        }

        if (rule.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(str)) {
            errors.push(messages.email || 'Please enter a valid email address.');
        }

        if (rule.integer || rule.min !== undefined || rule.max !== undefined) {
            if (rule.integer && !/^-?\d+$/.test(str)) {
                errors.push(messages.integer || 'Must be a whole number.');
            } else {
                const num = Number(str);

                if (Number.isNaN(num)) {
                    errors.push(messages.integer || 'Must be a valid number.');
                } else {
                    if (rule.min !== undefined && num < rule.min) {
                        errors.push(messages.min || `Must be at least ${rule.min}.`);
                    }
                    if (rule.max !== undefined && num > rule.max) {
                        errors.push(messages.max || `Must not exceed ${rule.max}.`);
                    }
                }
            }
        }

        if (rule.in && !rule.in.includes(str) && !rule.in.includes(Number(str))) {
            errors.push(messages.in || 'Invalid selection.');
        }

        if (rule.date) {
            const date = new Date(str);
            if (Number.isNaN(date.getTime())) {
                errors.push(messages.date || 'Please enter a valid date.');
            } else {
                if (rule.beforeToday) {
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    if (date >= today) {
                        errors.push(
                            messages.beforeToday ||
                                'Date cannot be in the future.',
                        );
                    }
                }
                if (rule.minDate) {
                    const min = new Date(rule.minDate);
                    if (date < min) {
                        errors.push(
                            messages.minDate || 'Please enter a valid date.',
                        );
                    }
                }
            }
        }

        return errors;
    }

    window.TheraLinkFormValidator = function (config) {
        const rules = config.rules || {};
        const messageMap = config.messages || {};

        return {
            clientErrors: {},

            getError(field) {
                const list = this.clientErrors[field];
                return list && list.length ? list[0] : null;
            },

            hasError(field) {
                return Boolean(this.getError(field));
            },

            clearErrors() {
                this.clientErrors = {};
            },

            clearFieldError(field) {
                if (!this.clientErrors[field]) {
                    return;
                }
                const next = { ...this.clientErrors };
                delete next[field];
                this.clientErrors = next;
            },

            validateField(field, value) {
                const rule = rules[field];
                if (!rule) {
                    return true;
                }

                const messages = messageMap[field] || {};
                const errors = validateValue(value, rule, messages);
                const next = { ...this.clientErrors };

                if (errors.length) {
                    next[field] = errors;
                } else {
                    delete next[field];
                }

                this.clientErrors = next;

                return errors.length === 0;
            },

            validateAll(data) {
                let valid = true;

                Object.keys(rules).forEach((field) => {
                    const value = data && Object.prototype.hasOwnProperty.call(data, field)
                        ? data[field]
                        : '';
                    if (!this.validateField(field, value)) {
                        valid = false;
                    }
                });

                return valid;
            },

            hasClientErrors() {
                return Object.keys(this.clientErrors).length > 0;
            },
        };
    };
})();
