<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/subscription.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    @php
        $previewPayload = $this->previewPayload;
        $accountContext = $this->accountContext;
        $periods = $previewPayload['periods'] ?? [1, 3, 6, 12];
        $plans = $previewPayload['plans'] ?? [];
        $hasActiveSubscription = (bool) ($accountContext['has_active_subscription'] ?? false);
    @endphp

    <script>
        window.physioSubscriptionPlansPayload = @js($previewPayload);
    </script>

    <div
        class="plans-view-mode"
        x-data="{
            selectedMonths: 1,
            periods: window.physioSubscriptionPlansPayload?.periods || [1, 3, 6, 12],
            plans: window.physioSubscriptionPlansPayload?.plans || [],
            hasActiveSubscription: @js($hasActiveSubscription),
            subscribeModalOpen: false,
            pendingPlan: null,
            periodLabel(months) {
                return months === 1 ? '1 month' : months + ' months';
            },
            planPeriod(plan) {
                if (!plan || !plan.periods) {
                    return null;
                }

                return plan.periods[String(this.selectedMonths)] || null;
            },
            planById(id) {
                return this.plans.find((plan) => plan.id === id) ?? null;
            },
            planPeriodById(id) {
                return this.planPeriod(this.planById(id));
            },
            pendingPeriodPricing() {
                if (!this.pendingPlan) {
                    return null;
                }

                return this.planPeriod(this.pendingPlan);
            },
            formatPeriodTab(months) {
                return months === 1 ? '1 mo' : months + ' mo';
            },
            openSubscribeModal(plan) {
                this.pendingPlan = plan;
                this.subscribeModalOpen = true;
            },
            closeSubscribeModal() {
                this.subscribeModalOpen = false;
                this.pendingPlan = null;
                this.$wire.resetSubscribeModal();
            },
        }"
        x-effect="document.body.style.overflow = subscribeModalOpen ? 'hidden' : ''"
    >
        <div class="plans-view-mode__shell">
            @include('filament.physio.pages.partials.current-subscription-banner', [
                'accountContext' => $accountContext,
            ])

            <div class="plans-view-mode__billing-bar" aria-label="Billing period">
                <span class="plans-view-mode__billing-label">Billing period</span>
                <div class="plans-view-mode__billing-toggle" role="tablist" aria-label="Select billing months">
                    <template x-for="months in periods" :key="months">
                        <button
                            type="button"
                            class="plans-view-mode__billing-toggle-btn"
                            x-bind:class="{ 'plans-view-mode__billing-toggle-btn--active': selectedMonths === months }"
                            x-on:click="selectedMonths = months"
                            x-bind:aria-selected="selectedMonths === months"
                            role="tab"
                            x-text="formatPeriodTab(months)"
                        ></button>
                    </template>
                </div>
            </div>

            @if ($plans === [])
                <div class="plans-view-mode__empty" role="status">
                    <div class="plans-view-mode__empty-icon-wrap">
                        <x-heroicon-o-rectangle-stack class="plans-view-mode__empty-icon" />
                    </div>
                    <h3 class="plans-view-mode__empty-title">No plans available</h3>
                    <p class="plans-view-mode__empty-copy">
                        Paid subscription plans will appear here when they are available.
                    </p>
                </div>
            @else
                <div class="plans-view-mode__grid" aria-live="polite">
                    @foreach ($plans as $plan)
                        @include('filament.physio.pages.partials.subscription-plan-card', [
                            'plan' => $plan,
                            'hasActiveSubscription' => $hasActiveSubscription,
                        ])
                    @endforeach
                </div>
            @endif

            @if ($hasActiveSubscription)
                <div class="physio-subscription-page-footer">
                    <button
                        type="button"
                        class="physio-subscription-page-footer__cancel-btn"
                        disabled
                        aria-disabled="true"
                        title="Cancellation will be available soon"
                    >
                        Cancel subscription
                    </button>
                    <p class="physio-subscription-page-footer__hint">
                        Subscription cancellation will be available in a future update.
                    </p>
                </div>
            @endif
        </div>

        @include('filament.physio.pages.partials.subscribe-confirmation-modal')
    </div>
</x-filament::page>
