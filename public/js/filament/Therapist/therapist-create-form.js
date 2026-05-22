/**
 * Add therapist modal — client validation (mirrors Therapists.php rules).
 */
(function () {
    'use strict';

    const PHONE_PATTERN = /^\+[1-9]\d{6,14}$/;
    const NAME_PATTERN = /^[\p{L}\p{M}\s'\-.]+$/u;
    const LICENSE_PATTERN = /^[A-Za-z0-9\-]+$/;

    window.therapistCreateFormValidator = function () {
        const validator = window.TheraLinkFormValidator({
            rules: {
                email: { required: true, email: true, maxLength: 255 },
                password: { required: true, minLength: 8, maxLength: 255 },
                first_name: {
                    required: true,
                    minLength: 1,
                    maxLength: 100,
                    pattern: NAME_PATTERN,
                },
                middle_name: {
                    required: false,
                    maxLength: 100,
                    pattern: NAME_PATTERN,
                },
                last_name: {
                    required: true,
                    minLength: 1,
                    maxLength: 100,
                    pattern: NAME_PATTERN,
                },
                phone: { required: true, pattern: PHONE_PATTERN, maxLength: 16 },
                date_of_birth: {
                    required: true,
                    date: true,
                    beforeToday: true,
                    minDate: '1900-01-01',
                },
                type: { required: true },
                license_nb: {
                    required: false,
                    maxLength: 50,
                    pattern: LICENSE_PATTERN,
                },
                clinic_address: { required: false, maxLength: 255 },
                plan_id: { required: true },
                duration_months: {
                    required: true,
                    in: ['3', '6', '12', 3, 6, 12],
                },
            },
            messages: {
                email: {
                    required: 'Email address is required.',
                    email: 'Please enter a valid email address.',
                    maxLength: 'Email must not exceed 255 characters.',
                },
                password: {
                    required: 'Password is required.',
                    minLength: 'Password must be at least 8 characters.',
                    maxLength: 'Password must not exceed 255 characters.',
                },
                first_name: {
                    required: 'First name is required.',
                    minLength: 'First name must be at least 1 character.',
                    maxLength: 'First name must not exceed 100 characters.',
                    pattern: 'First name contains invalid characters.',
                },
                middle_name: {
                    maxLength: 'Middle name must not exceed 100 characters.',
                    pattern: 'Middle name contains invalid characters.',
                },
                last_name: {
                    required: 'Last name is required.',
                    minLength: 'Last name must be at least 1 character.',
                    maxLength: 'Last name must not exceed 100 characters.',
                    pattern: 'Last name contains invalid characters.',
                },
                phone: {
                    required: 'Phone number is required.',
                    pattern:
                        'Phone number must start with + followed by digits (e.g. +9613000001).',
                    maxLength: 'Phone number is too long.',
                },
                date_of_birth: {
                    required: 'Date of birth is required.',
                    date: 'Please enter a valid date.',
                    beforeToday: 'Date of birth cannot be in the future.',
                    minDate: 'Please enter a valid date of birth.',
                },
                type: { required: 'Please select a therapist type.' },
                license_nb: {
                    maxLength: 'License number must not exceed 50 characters.',
                    pattern:
                        'License number may only contain letters, numbers, and hyphens.',
                },
                clinic_address: {
                    maxLength: 'Clinic address must not exceed 255 characters.',
                },
                plan_id: { required: 'Please select a subscription plan.' },
                duration_months: {
                    required: 'Please select a subscription duration.',
                    in: 'Invalid duration selected.',
                },
            },
        });

        return {
            clientErrors: {},
            submitting: false,
            showPassword: false,
            submitAttempted: false,

            syncErrors() {
                this.clientErrors = { ...validator.clientErrors };
            },

            getError(field) {
                const list = this.clientErrors[field];

                return list && list.length ? list[0] : null;
            },

            hasError(field) {
                return Boolean(this.clientErrors[field]?.length);
            },

            fieldInvalid(field) {
                return this.hasError(field);
            },

            hasClientErrors() {
                return Object.keys(this.clientErrors).length > 0;
            },

            submitDisabled() {
                return this.submitting || (this.submitAttempted && this.hasClientErrors());
            },

            readFormData() {
                const form = document.getElementById('at-form');
                if (!form) {
                    return { ...this.$wire.createData };
                }

                const data = { ...this.$wire.createData };
                form.querySelectorAll('[name]').forEach((el) => {
                    if (!el.name || el.type === 'submit' || el.type === 'button') {
                        return;
                    }
                    data[el.name] = el.value;
                });

                return data;
            },

            clearErrors() {
                validator.clearErrors();
                this.syncErrors();
                this.submitAttempted = false;
                this.submitting = false;
            },

            onFieldInput(field, event) {
                const value = event?.target?.value;

                if (this.submitAttempted && value !== undefined) {
                    validator.validateField(field, value);
                } else {
                    validator.clearFieldError(field);
                }

                this.syncErrors();
            },

            onFieldBlur(field, event) {
                validator.validateField(field, event.target.value);
                this.syncErrors();
            },

            focusFirstInvalid() {
                const el = document.querySelector(
                    '#at-form .tm-input.is-invalid, #at-form select.tm-input.is-invalid',
                );
                el?.focus();
            },

            async submitCreate() {
                if (this.submitting) {
                    return;
                }

                this.submitAttempted = true;
                const data = this.readFormData();

                if (!validator.validateAll(data)) {
                    this.syncErrors();
                    this.focusFirstInvalid();

                    return;
                }

                this.syncErrors();
                this.submitting = true;

                try {
                    await this.$wire.submitNewTherapist(data);
                } catch (error) {
                    this.clearErrors();
                }
            },
        };
    };
})();
