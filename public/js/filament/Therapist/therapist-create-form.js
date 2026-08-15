/**
 * Add therapist modal — client validation (mirrors Therapists.php rules).
 */
(function () {
    'use strict';

    const PHONE_PATTERN = /^\+[1-9]\d{6,14}$/;
    const NAME_PATTERN = /^\p{L}[\p{L}\p{M}\p{N}\s'\-.]*$/u;
    const LICENSE_PATTERN = /^[A-Za-z0-9\-]+$/;

    function phoneValueFromInput(input) {
        if (!input) {
            return '';
        }

        if (typeof window.theralinkReadPhoneE164 === 'function') {
            return window.theralinkReadPhoneE164(input);
        }

        // Fallback: hidden E.164 from <x-phone-country-input>.
        const clean = String(
            input.dataset?.lebanonPhoneE164 || input.value || '',
        ).replace(/[\s\-()]/g, '');
        const digits = clean.replace(/\D/g, '');

        if (digits.length < 7) {
            return '';
        }

        return clean.charAt(0) === '+' ? clean : `+${digits}`;
    }

    window.therapistCreateFormValidator = function (plansPayload) {
        const validator = window.TheraLinkFormValidator({
            rules: {
                email: { required: true, email: true, maxLength: 255 },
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
                },
            },
            messages: {
                email: {
                    required: 'Email address is required.',
                    email: 'Please enter a valid email address.',
                    maxLength: 'Email must not exceed 255 characters.',
                },
                first_name: {
                    required: 'First name is required.',
                    minLength: 'First name must be at least 1 character.',
                    maxLength: 'First name must not exceed 100 characters.',
                    pattern:
                        'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
                },
                middle_name: {
                    maxLength: 'Middle name must not exceed 100 characters.',
                    pattern:
                        'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
                },
                last_name: {
                    required: 'Last name is required.',
                    minLength: 'Last name must be at least 1 character.',
                    maxLength: 'Last name must not exceed 100 characters.',
                    pattern:
                        'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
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
            submitAttempted: false,

            pageScope() {
                const pageRoot = this.$el?.closest('.therapists-page');

                if (pageRoot && typeof Alpine !== 'undefined') {
                    return Alpine.$data(pageRoot);
                }

                return this.$root ?? null;
            },

            get submitting() {
                const scope = this.pageScope();

                return Boolean(scope?.therapistCreateSubmitting);
            },

            setSubmitting(value) {
                const scope = this.pageScope();

                if (scope && 'therapistCreateSubmitting' in scope) {
                    scope.therapistCreateSubmitting = value;
                }
            },

            // Subscription (plan-driven duration + discount)
            plans: plansPayload || {},
            selectedPlanId: '',
            durationValue: '',
            availableDurations: [],
            planDiscount: null,
            includeDiscount: false,

            onPlanChange(value) {
                this.preserveModalScroll(() => {
                    this.selectedPlanId = value || '';
                    const plan = this.plans[String(this.selectedPlanId)];
                    this.availableDurations = this.buildDurationOptions(plan);
                    this.planDiscount = plan ? (plan.discount || null) : null;
                    this.durationValue = '';
                    this.includeDiscount = false;

                    if (this.availableDurations.length === 1) {
                        this.durationValue = this.availableDurations[0].value;
                    }

                    if (this.isDaysDuration(this.durationValue)) {
                        this.includeDiscount = false;
                    }

                    validator.clearFieldError('duration_months');
                    this.syncErrors();
                });
            },

            preserveModalScroll(update) {
                const modalBody = this.$el?.closest('.tm-modal__body');
                const overlay = this.$el?.closest('.tm-overlay');
                const bodyTop = modalBody ? modalBody.scrollTop : 0;
                const overlayTop = overlay ? overlay.scrollTop : 0;
                const pageX = window.scrollX;
                const pageY = window.scrollY;

                update();

                this.$nextTick(() => {
                    if (modalBody) {
                        modalBody.scrollTop = bodyTop;
                    }
                    if (overlay) {
                        overlay.scrollTop = overlayTop;
                    }
                    window.scrollTo(pageX, pageY);
                });
            },

            resetCreateModalScroll() {
                const modalBody = this.$el?.closest('.tm-modal__body');
                const overlay = this.$el?.closest('.tm-overlay');

                if (modalBody) {
                    modalBody.scrollTop = 0;
                }
                if (overlay) {
                    overlay.scrollTop = 0;
                }
            },

            resetSubscription() {
                this.selectedPlanId = '';
                this.durationValue = '';
                this.availableDurations = [];
                this.planDiscount = null;
                this.includeDiscount = false;
            },

            buildDurationOptions(plan) {
                if (!plan) {
                    return [];
                }

                const options = (plan.durations || []).map((months) => ({
                    value: String(months),
                    label: months === 1 ? '1 month' : months + ' months',
                    kind: 'months',
                }));

                const days = Number(plan.duration_days || 0);

                if (days > 0) {
                    options.push({
                        value: 'd:' + days,
                        label: days === 1 ? '1 day' : days + ' days',
                        kind: 'days',
                    });
                }

                return options;
            },

            isDaysDuration(value) {
                return typeof value === 'string' && value.indexOf('d:') === 0;
            },

            durationLabel(value) {
                if (this.isDaysDuration(value)) {
                    const days = parseInt(String(value).slice(2), 10) || 0;

                    return days === 1 ? '1 day' : days + ' days';
                }

                const months = parseInt(value, 10) || 0;

                return months === 1 ? '1 month' : months + ' months';
            },

            formatMoney(amount) {
                const value = Number(amount) || 0;
                return Number.isInteger(value)
                    ? value.toLocaleString('en-US')
                    : value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },

            estimatedTotal() {
                const plan = this.plans[String(this.selectedPlanId)];
                if (!plan || !this.durationValue) {
                    return null;
                }

                if (this.isDaysDuration(this.durationValue)) {
                    return Math.max(Number(plan.price) || 0, 0);
                }

                const months = parseInt(this.durationValue, 10);
                if (!months) {
                    return null;
                }
                let total = plan.price * months;
                if (this.includeDiscount && this.planDiscount) {
                    if (this.planDiscount.type === 'percentage') {
                        total -= total * (this.planDiscount.value / 100);
                    } else {
                        total -= this.planDiscount.value;
                    }
                }
                return Math.max(total, 0);
            },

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

                    if (el.name === 'phone') {
                        data.phone = phoneValueFromInput(el);

                        return;
                    }

                    data[el.name] = el.value;
                });

                data.duration_months = this.durationValue || data.duration_months;
                data.plan_id = this.selectedPlanId || data.plan_id;
                data.include_discount = (this.selectedPlanId && this.planDiscount && this.includeDiscount && !this.isDaysDuration(this.durationValue))
                    ? '1'
                    : '0';
                data.discount_id = (data.include_discount === '1' && this.planDiscount)
                    ? String(this.planDiscount.id)
                    : '';

                return data;
            },

            clearErrors() {
                validator.clearErrors();
                this.syncErrors();
                this.submitAttempted = false;
            },

            onFieldInput(field, event) {
                const value =
                    field === 'phone'
                        ? phoneValueFromInput(event?.target)
                        : event?.target?.value;

                if (this.submitAttempted && value !== undefined) {
                    validator.validateField(field, value);
                } else {
                    validator.clearFieldError(field);
                }

                this.syncErrors();
            },

            onFieldBlur(field, event) {
                const value =
                    field === 'phone'
                        ? phoneValueFromInput(event?.target)
                        : event.target.value;

                validator.validateField(field, value);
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

                // Duration must be one of the durations the chosen plan offers.
                const allowedValues = this.availableDurations.map((opt) => opt.value);
                if (!allowedValues.includes(String(data.duration_months))) {
                    validator.clientErrors = {
                        ...validator.clientErrors,
                        duration_months: ['The selected duration is not available for this plan.'],
                    };
                    this.syncErrors();
                    this.focusFirstInvalid();

                    return;
                }

                this.syncErrors();
                this.setSubmitting(true);

                try {
                    await this.$wire.submitNewTherapist(data);
                } catch (error) {
                    this.setSubmitting(false);
                }

                const scope = this.pageScope();
                if (scope?.createModalOpen) {
                    this.setSubmitting(false);
                }
            },
        };
    };
})();
