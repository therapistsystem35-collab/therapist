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
                    <template x-for="plan in plans" :key="plan.id">
                        <article
                            class="plans-view-mode__card"
                            x-bind:class="{
                                'plans-view-mode__card--unavailable': !planPeriod(plan)?.available,
                            }"
                            x-bind:aria-label="plan.name + ' plan card'"
                        >
                            <div class="plans-view-mode__card-top">
                                <div>
                                    <h3 class="plans-view-mode__card-name" x-text="plan.name"></h3>
                                    <p
                                        class="plans-view-mode__card-desc"
                                        x-text="plan.desc !== '' ? plan.desc : 'Subscription tier'"
                                    ></p>
                                </div>
                                <span class="plans-view-mode__badge plans-view-mode__badge--success">Active</span>
                            </div>

                            <div class="plans-view-mode__pricing" aria-label="Price for selected period">
                                <template x-if="planPeriod(plan)?.available">
                                    <div class="plans-view-mode__pricing-inner">
                                        <template x-if="planPeriod(plan)?.has_discount">
                                            <div class="plans-view-mode__price-stack">
                                                <span
                                                    class="plans-view-mode__price-original"
                                                    x-text="planPeriod(plan)?.base_total_label"
                                                ></span>
                                                <span
                                                    class="plans-view-mode__price-amount"
                                                    x-text="planPeriod(plan)?.discounted_total_label"
                                                ></span>
                                            </div>
                                        </template>
                                        <template x-if="!planPeriod(plan)?.has_discount">
                                            <span
                                                class="plans-view-mode__price-amount"
                                                x-text="planPeriod(plan)?.base_total_label"
                                            ></span>
                                        </template>
                                        <p class="plans-view-mode__price-period">
                                            for <span x-text="periodLabel(selectedMonths)"></span>
                                        </p>
                                        <p class="plans-view-mode__price-monthly">
                                            <span x-text="plan.monthly_price_label"></span> / month
                                        </p>
                                    </div>
                                </template>
                                <template x-if="!planPeriod(plan)?.available">
                                    <div class="plans-view-mode__pricing-unavailable">
                                        <p class="plans-view-mode__pricing-unavailable-title">Not offered</p>
                                        <p class="plans-view-mode__pricing-unavailable-copy">
                                            This plan is not available for
                                            <span x-text="periodLabel(selectedMonths)"></span>.
                                        </p>
                                    </div>
                                </template>
                            </div>

                            <template x-if="planPeriod(plan)?.available && planPeriod(plan)?.has_discount">
                                <div class="plans-view-mode__discount-badge" aria-label="Active discount">
                                    <x-heroicon-o-tag class="plans-view-mode__discount-icon" />
                                    <div class="plans-view-mode__discount-copy">
                                        <span class="plans-view-mode__discount-label" x-text="planPeriod(plan)?.discount?.label"></span>
                                        <span class="plans-view-mode__discount-expiry" x-text="planPeriod(plan)?.discount?.expiry_label"></span>
                                    </div>
                                </div>
                            </template>

                            <div class="plans-view-mode__meta" aria-label="Plan limits">
                                <div class="plans-view-mode__meta-item">
                                    <span class="plans-view-mode__meta-label">Max patients</span>
                                    <span class="plans-view-mode__meta-value" x-text="'Up to ' + Number(plan.max_patients).toLocaleString()"></span>
                                </div>
                                <div class="plans-view-mode__meta-item">
                                    <span class="plans-view-mode__meta-label">Storage</span>
                                    <span class="plans-view-mode__meta-value" x-text="plan.max_storage_label"></span>
                                </div>
                            </div>

                            <ul class="plans-view-mode__features" aria-label="Included features">
                                <li class="plans-view-mode__feature">
                                    <span class="plans-view-mode__check" aria-hidden="true">
                                        <x-heroicon-o-check class="plans-view-mode__check-icon" />
                                    </span>
                                    <span x-text="'Up to ' + Number(plan.max_patients).toLocaleString() + ' patients'"></span>
                                </li>
                                <li class="plans-view-mode__feature">
                                    <span class="plans-view-mode__check" aria-hidden="true">
                                        <x-heroicon-o-check class="plans-view-mode__check-icon" />
                                    </span>
                                    <span x-text="plan.max_storage_label + ' total storage'"></span>
                                </li>
                            </ul>

                            <template x-if="planPeriod(plan)?.available && !hasActiveSubscription">
                                <div class="plans-view-mode__subscribe-wrap">
                                    <button
                                        type="button"
                                        class="plans-view-mode__subscribe-btn"
                                        x-on:click="openSubscribeModal(plan)"
                                    >
                                        Subscribe
                                    </button>
                                </div>
                            </template>
                        </article>
                    </template>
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
