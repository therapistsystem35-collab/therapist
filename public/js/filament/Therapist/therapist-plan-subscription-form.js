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
            livewireId: livewireId || null,
            selectedPlanId: '',
            durationValue: '',
            availableDurations: [],
            planDiscount: null,
            includeDiscount: false,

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

                const months = parseInt(data.duration_months, 10);
                const plan = this.plans[String(data.plan_id)];
                const allowedDurations = plan ? (plan.durations || []) : this.availableDurations;

                if (!allowedDurations.includes(months)) {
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
