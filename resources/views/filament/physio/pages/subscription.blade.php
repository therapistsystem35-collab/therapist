<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')

    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/subscription.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/subscription.css')) }}" rel="stylesheet">
    @endpush

    @php
        $previewPayload = $this->previewPayload;
        $accountContext = $this->accountContext;
        $periods = $previewPayload['periods'] ?? [1, 12];
        $plans = $previewPayload['plans'] ?? [];
        $hasActiveSubscription = (bool) ($accountContext['has_active_subscription'] ?? false);
        $plansPurchaseEnabled = $this->plansPurchaseEnabled;
        $subscribeLocked = $this->subscribeLocked;
        $subscribeLockedMessage = $this->subscribeLockedMessage;
        $cancellationGraceEndsAtLabel = $accountContext['cancellation_grace_ends_at_label'] ?? now()->addDays(7)->format('M j, Y');
        $whishFlash = session('whish_flash');
    @endphp

    @if (is_array($whishFlash) && filled($whishFlash['message'] ?? null))
        <div class="plans-view-mode__whish-flash plans-view-mode__whish-flash--{{ $whishFlash['type'] ?? 'info' }}" role="{{ ($whishFlash['type'] ?? '') === 'error' ? 'alert' : 'status' }}">
            {{ $whishFlash['message'] }}
        </div>
    @endif

    <div
        class="plans-view-mode"
        x-data="{
            selectedMonths: 1,
            subscriptionTab: 'plan',
            periods: @js($periods),
            plans: @js($plansPurchaseEnabled ? $plans : []),
            subscribeLocked: @entangle('subscribeLocked').live,
            planModalOpen: false,
            subscribeModalOpen: false,
            cancelModalOpen: false,
            subscribeSubmitting: false,
            cancelSubmitting: false,
            subscribeThankYouOpen: @entangle('subscribeThankYouOpen').live,
            subscribeThankYou: @entangle('subscribeThankYou').live,
            pendingPlan: null,
            periodLabel(months) { return months === 1 ? '1 month' : months + ' months'; },
            planPeriod(plan) { return plan?.periods?.[String(this.selectedMonths)] || null; },
            planById(id) { return this.plans.find((plan) => Number(plan.id) === Number(id)) ?? null; },
            planPeriodById(id) { return this.planPeriod(this.planById(id)); },
            pendingPeriodPricing() { return this.planPeriod(this.pendingPlan); },
            periodDisplayLabel(period, discounted = false) {
                if (! period) return '';
                return discounted
                    ? (period.discounted_display_label || period.discounted_total_label || '')
                    : (period.base_display_label || period.base_total_label || '');
            },
            periodSupportingLabel(period) { return period?.supporting_price_label || ''; },
            billingSummary(period) {
                if (! period) return '';
                return this.selectedMonths === 12
                    ? (period.discounted_total_label || period.base_total_label || '') + ' billed yearly'
                    : 'Billed monthly';
            },
            discountPillLabel(period) {
                const discount = period?.discount;
                if (! discount) return '';
                const expiry = (discount.expiry_label || '').replace(/^Valid until\s+/i, 'until ');
                return [discount.label || '', expiry === 'No expiry date' ? '' : expiry].filter(Boolean).join(' ');
            },
            newAccessEndsLabel() {
                const end = new Date();
                end.setDate(end.getDate() + (this.selectedMonths * 30));
                return end.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            },
            openPlanModal() { this.planModalOpen = true; },
            closePlanModal() { this.planModalOpen = false; },
            openSubscribeModal(plan) {
                if (this.subscribeLocked || ! plan) return;
                this.planModalOpen = false;
                this.pendingPlan = plan;
                this.subscribeModalOpen = true;
            },
            closeSubscribeModal(fromServer = false) {
                this.subscribeModalOpen = false;
                this.pendingPlan = null;
                this.subscribeSubmitting = false;
                if (! fromServer) this.$wire.resetSubscribeModal();
            },
            openCancelModal() { this.cancelModalOpen = true; },
            closeCancelModal(fromServer = false) {
                this.cancelModalOpen = false;
                this.cancelSubmitting = false;
                if (! fromServer) this.$wire.resetCancelSubscriptionModal();
            },
            closeSubscribeThankYouAlpine() {
                this.subscribeThankYouOpen = false;
                this.$wire.closeSubscribeThankYou();
            },
        }"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('subscription', (planModalOpen || subscribeModalOpen || cancelModalOpen || subscribeThankYouOpen))"
        x-on:close-cancel-subscription-modal.window="closeCancelModal(true)"
        x-on:close-subscribe-modal.window="closeSubscribeModal(true)"
    >
        <header class="plans-view-mode__header">
            <div>
                <h1 class="plans-view-mode__title">Subscription</h1>
                <p class="plans-view-mode__subtitle">Manage your plan, usage, and billing history.</p>
            </div>
            @if ($plansPurchaseEnabled)
                <button type="button" class="plans-view-mode__change-plan-btn" x-on:click="openPlanModal()">Change plan</button>
            @else
                <p class="plans-view-mode__changes-note">Plan changes are unavailable right now.</p>
            @endif
        </header>

        <main class="plans-view-mode__shell">
            <div class="plans-view-mode__tabs" role="tablist" aria-label="Subscription sections">
                <button
                    type="button"
                    class="plans-view-mode__tab"
                    id="subscription-tab-plan"
                    role="tab"
                    aria-controls="subscription-panel-plan"
                    x-bind:class="{ 'is-active': subscriptionTab === 'plan' }"
                    x-bind:aria-selected="subscriptionTab === 'plan' ? 'true' : 'false'"
                    x-on:click="subscriptionTab = 'plan'"
                >
                    Plan
                </button>
                <span class="plans-view-mode__tab-sep" aria-hidden="true"></span>
                <button
                    type="button"
                    class="plans-view-mode__tab"
                    id="subscription-tab-history"
                    role="tab"
                    aria-controls="subscription-panel-history"
                    x-bind:class="{ 'is-active': subscriptionTab === 'history' }"
                    x-bind:aria-selected="subscriptionTab === 'history' ? 'true' : 'false'"
                    x-on:click="subscriptionTab = 'history'"
                >
                    Subscription history
                </button>
            </div>

            <div
                id="subscription-panel-plan"
                role="tabpanel"
                aria-labelledby="subscription-tab-plan"
                x-show="subscriptionTab === 'plan'"
                x-cloak
                x-transition:enter="plans-view-mode__panel-in"
                x-transition:enter-start="is-start"
                x-transition:enter-end="is-end"
            >
                @include('filament.physio.pages.partials.subscription-overview', [
                    'accountContext' => $accountContext,
                    'plansPurchaseEnabled' => $plansPurchaseEnabled,
                ])
            </div>

            <section
                id="subscription-panel-history"
                class="physio-subscription-history"
                role="tabpanel"
                aria-labelledby="subscription-tab-history"
                x-show="subscriptionTab === 'history'"
                x-cloak
                x-transition:enter="plans-view-mode__panel-in"
                x-transition:enter-start="is-start"
                x-transition:enter-end="is-end"
            >
                <div class="physio-subscription-history__head">
                    <h2 id="physio-subscription-history-heading" class="physio-subscription-history__title">Subscription history</h2>
                    <p class="physio-subscription-history__subtitle">Past subscriptions and bonus days recorded on your account.</p>
                </div>
                @livewire(\App\Filament\Physio\Livewire\SubscriptionHistoryTable::class)
            </section>
        </main>

        @if ($plansPurchaseEnabled)
            @include('filament.physio.pages.partials.change-plan-modal', [
                'plans' => $plans,
                'accountContext' => $accountContext,
                'subscribeLocked' => $subscribeLocked,
                'subscribeLockedMessage' => $subscribeLockedMessage,
            ])
            @include('filament.physio.pages.partials.subscribe-confirmation-modal', [
                'hasActiveSubscription' => $hasActiveSubscription,
                'accountContext' => $accountContext,
            ])
            @include('filament.physio.pages.partials.subscribe-thank-you-modal')
        @endif
        @include('filament.physio.pages.partials.cancel-subscription-modal', ['graceEndsAtLabel' => $cancellationGraceEndsAtLabel])
    </div>
</x-filament::page>
