<div
    class="therapist-details__tab-island space-y-6"
    wire:key="admin-therapist-subscription-tab-{{ $therapistId }}"
    x-data="{
        livewireId: @js($this->getId()),
        livewire() {
            return Livewire.find(this.livewireId);
        },
        planSubscriptionModalOpen: false,
        manualDaysModalOpen: false,
        referralGiftModalOpen: false,
        planSubscriptionSubmitting: false,
        manualDaysSubmitting: false,
        referralGiftSubmitting: false,
        subscriptionSummary: {
            plan: @js($subscriptionPlan),
            status: @js($subscriptionStatus),
            renewalDate: @js($renewalDate),
            endsAt: @js($subscriptionEndsAt),
            endsAtHuman: @js($subscriptionEndsAtHuman),
            daysRemaining: @js($subscriptionDaysRemaining),
            endsState: @js($subscriptionEndsState),
        },
        syncSubscriptionSummaryFromWire() {
            const wire = this.livewire();
            if (!wire) {
                return;
            }

            this.subscriptionSummary = {
                plan: wire.subscriptionPlan ?? '',
                status: wire.subscriptionStatus ?? '',
                renewalDate: wire.renewalDate ?? '',
                endsAt: wire.subscriptionEndsAt ?? '',
                endsAtHuman: wire.subscriptionEndsAtHuman ?? '',
                daysRemaining: wire.subscriptionDaysRemaining ?? null,
                endsState: wire.subscriptionEndsState ?? 'none',
            };
        },
        subscriptionStatusVariant() {
            const status = this.subscriptionSummary.status;
            if (status === 'Active') {
                return 'success';
            }
            if (status === 'Trial' || status === 'None') {
                return 'neutral';
            }

            return 'danger';
        },
        subscriptionEndsSubtext() {
            if (this.subscriptionSummary.endsState === 'expired') {
                return `Expired ${this.subscriptionSummary.endsAtHuman}`;
            }

            return `Ends ${this.subscriptionSummary.endsAtHuman}`;
        },
        subscriptionEndsBadgeLabel() {
            const daysRemaining = this.subscriptionSummary.daysRemaining;
            if (this.subscriptionSummary.endsState === 'expired') {
                return 'Expired';
            }
            if (daysRemaining === 0) {
                return 'Ends today';
            }
            if (daysRemaining === 1) {
                return '1 day left';
            }
            if (daysRemaining !== null && daysRemaining !== undefined) {
                return `${daysRemaining} days left`;
            }

            return '';
        },
        closePlanSubscriptionModal() {
            this.planSubscriptionModalOpen = false;
            this.planSubscriptionSubmitting = false;
            this.livewire().resetPlanSubscriptionForm();
        },
        closeManualDaysModal() {
            this.manualDaysModalOpen = false;
            this.manualDaysSubmitting = false;
            this.livewire().resetManualDaysForm();
        },
        closeReferralGiftModal() {
            this.referralGiftModalOpen = false;
            this.referralGiftSubmitting = false;
            this.livewire().resetReferralGiftForm();
        },
        submitManualDaysForm(formEl) {
            if (this.manualDaysSubmitting) {
                return;
            }

            if (!formEl || !formEl.reportValidity()) {
                return;
            }

            const wire = this.livewire();

            if (!wire) {
                return;
            }

            this.manualDaysSubmitting = true;

            wire.submitManualDays({
                days: formEl.querySelector('#td-md-days')?.value ?? '',
                notes: formEl.querySelector('#td-md-notes')?.value ?? '',
            }).then(() => this.syncSubscriptionSummaryFromWire())
                .finally(() => {
                    this.manualDaysSubmitting = false;
                });
        },
        submitReferralGiftForm(formEl) {
            if (this.referralGiftSubmitting) {
                return;
            }

            if (!formEl || !formEl.reportValidity()) {
                return;
            }

            const wire = this.livewire();

            if (!wire) {
                return;
            }

            this.referralGiftSubmitting = true;

            wire.submitReferralGift({
                notes: formEl.querySelector('#td-rg-notes')?.value ?? '',
            }).then(() => this.syncSubscriptionSummaryFromWire())
                .finally(() => {
                    this.referralGiftSubmitting = false;
                });
        },
    }"
    x-on:close-plan-subscription-modal.window="closePlanSubscriptionModal(); syncSubscriptionSummaryFromWire()"
    x-on:close-manual-days-subscription-modal.window="closeManualDaysModal(); syncSubscriptionSummaryFromWire()"
    x-on:close-referral-gift-modal.window="closeReferralGiftModal(); syncSubscriptionSummaryFromWire()"
    x-on:therapist-subscriptions-changed.window="syncSubscriptionSummaryFromWire()"
    x-effect="document.body.style.overflow = (planSubscriptionModalOpen || manualDaysModalOpen || referralGiftModalOpen) ? 'hidden' : (document.body.style.overflow === 'hidden' ? document.body.style.overflow : '')"
>
    <div class="therapist-details__grid" aria-label="Subscription details">
        @include('filament.admin.TherapistPage.partials.therapist-subscription-summary-section')
    </div>

    @include('filament.admin.TherapistPage.partials.therapist-subscription-actions-section')
    @include('filament.admin.TherapistPage.partials.therapist-subscriptions-section')

    @include('filament.admin.TherapistPage.partials.add-plan-subscription-modal')
    @include('filament.admin.TherapistPage.partials.add-manual-days-subscription-modal')
    @include('filament.admin.TherapistPage.partials.send-referral-gift-modal')

    @php
        $planSubscriptionJsPath = public_path('js/filament/Therapist/therapist-plan-subscription-form.js');
        $planSubscriptionJsVer = is_file($planSubscriptionJsPath) ? (string) filemtime($planSubscriptionJsPath) : (string) time();
    @endphp
    <script src="{{ asset('js/filament/Therapist/therapist-plan-subscription-form.js') }}?v={{ $planSubscriptionJsVer }}"></script>
</div>
