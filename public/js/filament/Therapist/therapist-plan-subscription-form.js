/**
 * Therapist details — assign plan subscription modal (client validation).
 */
(function () {
    'use strict';

    window.therapistPlanSubscriptionFormValidator = function (plansPayload, livewireId) {
        const validator = window.TheraLinkFormValidator({
            rules: {
                plan_id: { required: true },
                duration_months: { required: true },
                extra_days: { integer: true, min: 1, max: 1000 },
                extra_days_notes: { maxLength: 500 },
            },
            messages: {
                plan_id: { required: 'Please select a subscription plan.' },
                duration_months: { required: 'Please select a subscription duration.' },
                extra_days: {
                    integer: 'Extra days must be a whole number.',
                    min: 'Extra days must be at least 1.',
                    max: 'Extra days cannot exceed 1000.',
                },
                extra_days_notes: {
                    maxLength: 'Notes must not exceed 500 characters.',
                },
            },
        });

        return {
            clientErrors: {},
            submitAttempted: false,
            plans: plansPayload || {},
            livewireId: livewireId || null,
            selectedPlanId: '',
            durationValue: '',
            availableDurations: [],
            planDiscount: null,
            includeDiscount: false,
            customMonths: '1',
            customPercent: 0,
            extraDays: '',
            extraDaysNotes: '',

            pageScope() {
                let el = this.$el?.parentElement;

                while (el) {
                    if (typeof Alpine !== 'undefined') {
                        const data = Alpine.$data(el);

                        if (data && 'planSubscriptionSubmitting' in data) {
                            return data;
                        }
                    }

                    el = el.parentElement;
                }

                return this.$root ?? null;
            },

            resolveWire() {
                if (this.livewireId && typeof Livewire !== 'undefined' && typeof Livewire.find === 'function') {
                    return Livewire.find(this.livewireId);
                }

                if (this.$wire) {
                    return this.$wire;
                }

                const host = this.$el?.closest('[wire\\:id]');

                if (host && typeof Livewire !== 'undefined' && typeof Livewire.find === 'function') {
                    const id = host.getAttribute('wire:id');

                    if (id) {
                        return Livewire.find(id);
                    }
                }

                return null;
            },

            get submitting() {
                return Boolean(this.pageScope()?.planSubscriptionSubmitting);
            },

            setSubmitting(value) {
                const scope = this.pageScope();

                if (scope && 'planSubscriptionSubmitting' in scope) {
                    scope.planSubscriptionSubmitting = value;
                }
            },

            onPlanChange(value) {
                this.selectedPlanId = value || '';
                const plan = this.plans[String(this.selectedPlanId)];
                this.availableDurations = this.buildDurationOptions(plan);
                this.planDiscount = plan ? (plan.discount || null) : null;
                this.durationValue = '';
                this.includeDiscount = false;
                this.customMonths = '1';
                this.customPercent = 0;

                // Custom terms are opt-in, so they never count towards auto-selection.
                const catalogDurations = this.availableDurations.filter((opt) => opt.kind !== 'custom');

                if (catalogDurations.length === 1) {
                    this.durationValue = catalogDurations[0].value;
                }

                if (this.isDaysDuration(this.durationValue)) {
                    this.includeDiscount = false;
                    this.planDiscount = null;
                }

                validator.clearFieldError('duration_months');
                this.syncErrors();
            },

            resetSubscription() {
                this.selectedPlanId = '';
                this.durationValue = '';
                this.availableDurations = [];
                this.planDiscount = null;
                this.includeDiscount = false;
                this.customMonths = '1';
                this.customPercent = 0;
                this.extraDays = '';
                this.extraDaysNotes = '';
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

                if (plan.allows_custom) {
                    options.push({
                        value: 'c:',
                        label: 'Custom duration…',
                        kind: 'custom',
                    });
                }

                return options;
            },

            isDaysDuration(value) {
                return typeof value === 'string' && value.indexOf('d:') === 0;
            },

            isCustomDuration(value) {
                return typeof value === 'string' && value.indexOf('c:') === 0;
            },

            customMonthOptions() {
                return [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
            },

            normalizedCustomPercent() {
                const percent = Number(this.customPercent);

                if (!Number.isFinite(percent)) {
                    return 0;
                }

                return Math.min(Math.max(percent, 0), 100);
            },

            // The catalog discount only applies to month periods the discount itself covers.
            catalogDiscountAvailable() {
                if (!this.selectedPlanId || !this.planDiscount) {
                    return false;
                }

                if (this.isDaysDuration(this.durationValue) || this.isCustomDuration(this.durationValue)) {
                    return false;
                }

                if (!this.durationValue) {
                    return false;
                }

                const durations = this.planDiscount.durations;

                if (!Array.isArray(durations)) {
                    return true;
                }

                return durations.includes(parseInt(this.durationValue, 10));
            },

            durationLabel(value) {
                if (this.isDaysDuration(value)) {
                    const days = parseInt(String(value).slice(2), 10) || 0;

                    return days === 1 ? '1 day' : days + ' days';
                }

                if (this.isCustomDuration(value)) {
                    const customMonths = parseInt(this.customMonths, 10) || 0;

                    return customMonths === 1 ? '1 month' : customMonths + ' months';
                }

                const months = parseInt(value, 10) || 0;

                return months === 1 ? '1 month' : months + ' months';
            },

            durationHintSuffix() {
                return this.isDaysDuration(this.durationValue)
                    ? ''
                    : ' (30 days per month)';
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

                if (this.isCustomDuration(this.durationValue)) {
                    const customMonths = parseInt(this.customMonths, 10);

                    if (!customMonths) {
                        return null;
                    }

                    const gross = (Number(plan.price) || 0) * customMonths;
                    const net = gross - (gross * (this.normalizedCustomPercent() / 100));

                    return Math.round(Math.max(net, 0) * 100) / 100;
                }

                const months = parseInt(this.durationValue, 10);

                if (!months) {
                    return null;
                }

                let total = plan.price * months;

                if (this.includeDiscount && this.catalogDiscountAvailable()) {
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
                const form = document.getElementById('td-ps-form');
                const data = {
                    plan_id: '',
                    duration_months: '',
                    custom_discount_percent: '',
                    include_discount: '0',
                    discount_id: '',
                    extra_days: '',
                    extra_days_notes: '',
                };

                if (!form) {
                    return data;
                }

                form.querySelectorAll('[name]').forEach((el) => {
                    if (!el.name || el.type === 'submit' || el.type === 'button') {
                        return;
                    }

                    data[el.name] = el.value;
                });

                data.plan_id = this.selectedPlanId || data.plan_id;
                data.extra_days = String(this.extraDays ?? '').trim();
                data.extra_days_notes = String(this.extraDaysNotes ?? '').trim();

                if (this.isCustomDuration(this.durationValue)) {
                    data.duration_months = 'c:' + (parseInt(this.customMonths, 10) || 0);
                    data.custom_discount_percent = String(this.normalizedCustomPercent());
                    data.include_discount = '0';
                    data.discount_id = '';

                    return data;
                }

                data.duration_months = this.durationValue || data.duration_months;
                data.custom_discount_percent = '';
                data.include_discount = (this.includeDiscount && this.catalogDiscountAvailable()) ? '1' : '0';
                data.discount_id = (data.include_discount === '1' && this.planDiscount)
                    ? String(this.planDiscount.id)
                    : '';

                return data;
            },

            clearErrors() {
                validator.clearErrors();
                this.syncErrors();
                this.submitAttempted = false;
                this.setSubmitting(false);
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
                    '#td-ps-form .tm-input.is-invalid, #td-ps-form select.tm-input.is-invalid',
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

                const plan = this.plans[String(data.plan_id)];
                const allowedValues = this.buildDurationOptions(plan).map((opt) => opt.value);
                const customMonths = this.isCustomDuration(data.duration_months)
                    ? parseInt(String(data.duration_months).slice(2), 10)
                    : null;

                if (customMonths !== null) {
                    if (!allowedValues.includes('c:') || !(customMonths >= 1 && customMonths <= 12)) {
                        validator.clientErrors = {
                            ...validator.clientErrors,
                            duration_months: ['Custom duration must be between 1 and 12 months.'],
                        };
                        this.syncErrors();
                        this.focusFirstInvalid();

                        return;
                    }
                } else if (!allowedValues.includes(String(data.duration_months))) {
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

                const wire = this.resolveWire();

                if (!wire || typeof wire.submitPlanSubscription !== 'function') {
                    this.setSubmitting(false);

                    return;
                }

                try {
                    await wire.submitPlanSubscription(data);
                    const scope = this.pageScope();

                    if (scope && typeof scope.syncSubscriptionSummaryFromWire === 'function') {
                        scope.syncSubscriptionSummaryFromWire();
                    }
                } catch (error) {
                    // Keep form data; server toast handles the failure message.
                } finally {
                    this.setSubmitting(false);
                }
            },
        };
    };
})();
