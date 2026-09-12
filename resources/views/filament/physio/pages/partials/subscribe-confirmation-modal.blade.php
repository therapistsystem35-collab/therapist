<x-form-modal
    title="Confirm subscription"
    subtitle="Review your plan before continuing."
    alpine-show="subscribeModalOpen"
    wire-reset-method="resetSubscribeModal"
    alpine-close-method="closeSubscribeModal"
    lock-when="subscribeSubmitting"
    dialog-id="physio-subscribe"
>
    <div x-show="pendingPlan" x-cloak>
        <div class="tm-form-body">
            <div class="tm-section">
                <p class="tm-section__title">Plan summary</p>
                <div class="physio-subscribe-summary">
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Plan</span>
                        <span class="physio-subscribe-summary__value" x-text="pendingPlan?.name"></span>
                    </div>
                    <div class="physio-subscribe-summary__row" x-show="pendingPlan?.desc">
                        <span class="physio-subscribe-summary__label">Description</span>
                        <span
                            class="physio-subscribe-summary__value physio-subscribe-summary__value--muted"
                            x-text="pendingPlan?.desc"
                        ></span>
                    </div>
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Billing period</span>
                        <span class="physio-subscribe-summary__value" x-text="periodLabel(selectedMonths)"></span>
                    </div>
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Total due</span>
                        <span class="physio-subscribe-summary__value physio-subscribe-summary__value--price">
                            <template x-if="pendingPeriodPricing()?.has_discount">
                                <span>
                                    <span
                                        class="physio-subscribe-summary__price-original"
                                        x-text="pendingPeriodPricing()?.base_total_label"
                                    ></span>
                                    <span x-text="pendingPeriodPricing()?.discounted_total_label"></span>
                                </span>
                            </template>
                            <template x-if="! pendingPeriodPricing()?.has_discount">
                                <span x-text="pendingPeriodPricing()?.base_total_label"></span>
                            </template>
                        </span>
                    </div>
                    <div class="physio-subscribe-summary__row" x-show="selectedMonths === 12" x-cloak>
                        <span class="physio-subscribe-summary__label">Display rate</span>
                        <span class="physio-subscribe-summary__value physio-subscribe-summary__value--muted">
                            <template x-if="pendingPeriodPricing()?.has_discount">
                                <span>
                                    <span
                                        class="physio-subscribe-summary__price-original"
                                        x-text="periodDisplayLabel(pendingPeriodPricing(), false)"
                                    ></span>
                                    <span x-text="periodDisplayLabel(pendingPeriodPricing(), true) + ' / month'"></span>
                                </span>
                            </template>
                            <template x-if="! pendingPeriodPricing()?.has_discount">
                                <span x-text="periodDisplayLabel(pendingPeriodPricing(), false) + ' / month'"></span>
                            </template>
                        </span>
                    </div>
                    <div
                        class="physio-subscribe-summary__row"
                        x-show="pendingPlan?.active_discount"
                        x-cloak
                    >
                        <span class="physio-subscribe-summary__label">Discount</span>
                        <span class="physio-subscribe-summary__value physio-subscribe-summary__value--discount">
                            <span x-text="pendingPlan?.active_discount?.label"></span>
                            <template x-if="! pendingPeriodPricing()?.has_discount">
                                <span
                                    class="physio-subscribe-summary__discount-note"
                                    x-text="' (applies to ' + (pendingPlan?.active_discount?.periods_label || '') + ')'"
                                ></span>
                            </template>
                        </span>
                    </div>
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Max patients</span>
                        <span
                            class="physio-subscribe-summary__value"
                            x-text="'Up to ' + Number(pendingPlan?.max_patients || 0).toLocaleString()"
                        ></span>
                    </div>
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Storage</span>
                        <span class="physio-subscribe-summary__value" x-text="pendingPlan?.max_storage_label"></span>
                    </div>
                </div>

                <div class="physio-subscribe-confirmation__notice" role="note">
                    <p class="physio-subscribe-confirmation__notice-title">Before you confirm</p>
                    <ul class="physio-subscribe-confirmation__notice-list">
                        @if ($hasActiveSubscription)
                            <li>
                                Your current plan (<strong>{{ $accountContext['current_plan_name'] ?? 'your current plan' }}</strong>) will be
                                <strong>cancelled immediately</strong> when you confirm.
                            </li>
                            <li>
                                Any remaining time on your current subscription
                                @if (($accountContext['days_remaining'] ?? null) !== null && ($accountContext['subscription_ends_at_label'] ?? null) !== null)
                                    @php
                                        $daysRemaining = (int) $accountContext['days_remaining'];
                                        $daysLabel = match (true) {
                                            $daysRemaining === 0 => 'ends today',
                                            $daysRemaining === 1 => '1 day left',
                                            default => number_format($daysRemaining).' days left',
                                        };
                                    @endphp
                                    (<strong>{{ $daysLabel }}</strong>, access until <strong>{{ $accountContext['subscription_ends_at_label'] }}</strong>)
                                @endif
                                <strong>will not carry over</strong>.
                            </li>
                            <li>
                                Your new <strong x-text="pendingPlan?.name"></strong> plan starts today; access
                                continues until <strong x-text="newAccessEndsLabel()"></strong>.
                            </li>
                            <li>Patient and storage limits will update to match the new plan.</li>
                        @else
                            <li>
                                Your new plan starts today and runs for
                                <strong x-text="periodLabel(selectedMonths)"></strong>.
                            </li>
                            <li>
                                Access continues until <strong x-text="newAccessEndsLabel()"></strong>.
                            </li>
                            <li>Your patient and storage limits will be set to this plan&apos;s caps.</li>
                        @endif
                        <li>
                            Demo checkout completes instantly — no card required. A real payment gateway can be
                            connected later.
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="subscribeSubmitting"
                x-on:click="if (! subscribeSubmitting) { closeSubscribeModal(); }"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="! pendingPlan || subscribeSubmitting"
                x-on:click="
                    if (subscribeSubmitting || ! pendingPlan) return;
                    subscribeSubmitting = true;
                    $wire.confirmSubscribe(pendingPlan.id, selectedMonths).finally(() => { subscribeSubmitting = false; });
                "
            >
                <x-loading.busy-button
                    alpine-busy="subscribeSubmitting"
                    idle-label="Confirm & subscribe"
                    busy-label="Processing…"
                />
            </button>
        </div>
    </div>
</x-form-modal>
