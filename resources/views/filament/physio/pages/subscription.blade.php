<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')

    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/subscription.css') }}" rel="stylesheet">
    @endpush

    @php
        $previewPayload = $this->previewPayload;
        $accountContext = $this->accountContext;
        $periods = $previewPayload['periods'] ?? [1, 12];
        $plans = $previewPayload['plans'] ?? [];
        $hasActiveSubscription = (bool) ($accountContext['has_active_subscription'] ?? false);
        $canCancelSubscription = (bool) ($accountContext['can_cancel_subscription'] ?? false);
        $plansPurchaseEnabled = $this->plansPurchaseEnabled;
        $subscribeLocked = $this->subscribeLocked;
        $subscribeLockedMessage = $this->subscribeLockedMessage;
        $cancellationGraceEndsAtLabel = $accountContext['cancellation_grace_ends_at_label']
            ?? now()->addDays(7)->format('M j, Y');
        $whishFlash = session('whish_flash');
    @endphp

    @if (is_array($whishFlash) && filled($whishFlash['message'] ?? null))
        <div
            class="plans-view-mode__whish-flash plans-view-mode__whish-flash--{{ $whishFlash['type'] ?? 'info' }} mb-4 px-4 py-3.5 text-sm"
            role="{{ ($whishFlash['type'] ?? '') === 'error' ? 'alert' : 'status' }}"
        >
            {{ $whishFlash['message'] }}
        </div>
    @endif

    <div
        class="plans-view-mode"
        x-data="{
            selectedMonths: 1,
            periods: @js($periods),
            plans: @js($plansPurchaseEnabled ? $plans : []),
            hasActiveSubscription: @js($hasActiveSubscription),
            subscribeLocked: @js($subscribeLocked),
            subscribeModalOpen: false,
            cancelModalOpen: false,
            subscribeSubmitting: false,
            cancelSubmitting: false,
            subscribeThankYouOpen: @entangle('subscribeThankYouOpen').live,
            subscribeThankYou: @entangle('subscribeThankYou').live,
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
            periodDisplayLabel(period, discounted = false) {
                if (!period) {
                    return '';
                }

                return discounted
                    ? (period.discounted_display_label || period.discounted_total_label || '')
                    : (period.base_display_label || period.base_total_label || '');
            },
            periodSupportingLabel(period) {
                return period?.supporting_price_label || '';
            },
            newAccessEndsLabel() {
                const daysToAdd = this.selectedMonths * 30;
                const end = new Date();
                end.setDate(end.getDate() + daysToAdd);

                return end.toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric',
                });
            },
            formatPeriodTab(months) {
                return months === 1 ? '1 mo' : months + ' mo';
            },
            syncGateFromWire() {
                this.subscribeLocked = !!this.$wire.subscribeLocked;
                const ctx = this.$wire.accountContext;
                if (ctx && typeof ctx === 'object') {
                    this.hasActiveSubscription = !!ctx.has_active_subscription;
                }
            },
            openSubscribeModal(plan) {
                this.syncGateFromWire();
                if (this.subscribeLocked) {
                    return;
                }

                this.pendingPlan = plan;
                this.subscribeModalOpen = true;
            },
            closeSubscribeModal(fromServer = false) {
                this.subscribeModalOpen = false;
                this.pendingPlan = null;
                this.subscribeSubmitting = false;
                if (! fromServer) {
                    this.$wire.resetSubscribeModal();
                }
            },
            openCancelModal() {
                this.cancelModalOpen = true;
            },
            closeCancelModal(fromServer = false) {
                this.cancelModalOpen = false;
                this.cancelSubmitting = false;
                if (! fromServer) {
                    this.$wire.resetCancelSubscriptionModal();
                }
            },
            closeSubscribeThankYouAlpine() {
                this.subscribeThankYouOpen = false;
                this.$wire.closeSubscribeThankYou();
            },
        }"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('subscription', (subscribeModalOpen || cancelModalOpen || subscribeThankYouOpen))"
        x-on:therapist-subscriptions-changed.window="syncGateFromWire()"
        x-on:close-cancel-subscription-modal.window="closeCancelModal(true)"
        x-on:close-subscribe-modal.window="closeSubscribeModal(true)"
    >
        <header class="plans-view-mode__header">
            <div>
                <h1 class="plans-view-mode__title">Subscription</h1>
                <p class="plans-view-mode__subtitle">Compare plans and manage your TheraLink subscription.</p>
            </div>
        </header>

        <div class="plans-view-mode__shell">
            @include('filament.physio.pages.partials.subscription-overview', [
                'accountContext' => $accountContext,
                'plansPurchaseEnabled' => $plansPurchaseEnabled,
            ])

            @if ($plansPurchaseEnabled && $subscribeLocked)
                <div class="plans-view-mode__renew-lock" role="status">
                    <span class="plans-view-mode__renew-lock-icon" aria-hidden="true">
                        <x-heroicon-o-lock-closed class="size-4" />
                    </span>
                    <div class="plans-view-mode__renew-lock-copy">
                        <p class="plans-view-mode__renew-lock-title">Renewal locked</p>
                        <p class="plans-view-mode__renew-lock-text">{{ $subscribeLockedMessage }}</p>
                    </div>
                </div>
            @endif

            @if ($plansPurchaseEnabled)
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
                    <x-ui.empty-state
                        title="No plans available"
                        description="Paid subscription plans will appear here when they are available."
                        icon="rectangle-stack"
                    />
                @else
                    <div class="plans-view-mode__grid" aria-live="polite">
                        @foreach ($plans as $plan)
                            @include('filament.physio.pages.partials.subscription-plan-card', [
                                'plan' => $plan,
                                'subscribeLocked' => $subscribeLocked,
                                'subscribeLockedMessage' => $subscribeLockedMessage,
                            ])
                        @endforeach
                    </div>
                @endif
            @endif

            @if ($canCancelSubscription)
                <div class="physio-subscription-page-footer">
                    <button
                        type="button"
                        class="physio-subscription-page-footer__cancel-btn"
                        x-on:click="openCancelModal()"
                    >
                        Cancel subscription
                    </button>
                    <p class="physio-subscription-page-footer__hint">
                        You can cancel anytime. A 7-day grace period applies after cancellation.
                    </p>
                </div>
            @endif

            <section
                class="physio-subscription-history"
                aria-labelledby="physio-subscription-history-heading"
            >
                <div class="physio-subscription-history__head">
                    <div>
                        <h2 id="physio-subscription-history-heading" class="physio-subscription-history__title">
                            Subscription history
                        </h2>
                        <p class="physio-subscription-history__subtitle">
                            Past plan assignments and extensions recorded on your account.
                        </p>
                    </div>
                </div>

                @livewire(\App\Filament\Physio\Livewire\SubscriptionHistoryTable::class)
            </section>
        </div>

        @if ($plansPurchaseEnabled)
            @include('filament.physio.pages.partials.subscribe-confirmation-modal', [
                'hasActiveSubscription' => $hasActiveSubscription,
                'accountContext' => $accountContext,
            ])
            @include('filament.physio.pages.partials.subscribe-thank-you-modal')
        @endif
        @include('filament.physio.pages.partials.cancel-subscription-modal', [
            'graceEndsAtLabel' => $cancellationGraceEndsAtLabel,
        ])
    </div>
</x-filament::page>
