/**
 * Therapist details — assign plan subscription modal (client validation).
 */
(function () {
    'use strict';

    window.therapistPlanSubscriptionFormValidator = function (plansPayload) {
        const validator = window.TheraLinkFormValidator({
            rules: {
                plan_id: { required: true },
                duration_months: { required: true },
            },
            messages: {
                plan_id: { required: 'Please select a subscription plan.' },
                duration_months: { required: 'Please select a subscription duration.' },
            },
        });

        return {
            clientErrors: {},
            submitAttempted: false,
            plans: plansPayload || {},
            selectedPlanId: '',
            durationValue: '',
            availableDurations: [],
            planDiscount: null,
            includeDiscount: false,

            pageScope() {
                const pageShell = this.$el?.closest('.admin-page-shell');

                if (pageShell && typeof Alpine !== 'undefined') {
                    return Alpine.$data(pageShell);
                }

                return this.$root ?? null;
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
                this.availableDurations = plan ? (plan.durations || []) : [];
                this.planDiscount = plan ? (plan.discount || null) : null;
                this.durationValue = '';
                this.includeDiscount = false;
                validator.clearFieldError('duration_months');
                this.syncErrors();
            },

            resetSubscription() {
                this.selectedPlanId = '';
                this.durationValue = '';
                this.availableDurations = [];
                this.planDiscount = null;
                this.includeDiscount = false;
            },

            durationLabel(months) {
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

                if (!plan) {
                    return null;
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

            fieldInvalid(field) {
                return Boolean(this.clientErrors[field]?.length);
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
                    include_discount: '0',
                    discount_id: '',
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

                data.duration_months = this.durationValue || data.duration_months;
                data.plan_id = this.selectedPlanId || data.plan_id;
                data.include_discount = (this.selectedPlanId && this.planDiscount && this.includeDiscount) ? '1' : '0';
                data.discount_id = (this.selectedPlanId && this.planDiscount && this.includeDiscount)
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

                const months = parseInt(data.duration_months, 10);

                if (!this.availableDurations.includes(months)) {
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
                    await this.$wire.submitPlanSubscription(data);
                } finally {
                    this.setSubmitting(false);
                }
            },
        };
    };
})();
