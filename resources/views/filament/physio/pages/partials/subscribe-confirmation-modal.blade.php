<x-form-modal
    title="Confirm subscription"
    subtitle="Review your plan before continuing."
    alpine-show="subscribeModalOpen"
    wire-reset-method="resetSubscribeModal"
    alpine-close-method="closeSubscribeModal"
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
                <p class="tm-hint" style="margin-top: 1rem;">
                    Demo checkout completes instantly — no card required. A real payment gateway can be connected later.
                </p>
            </div>
        </div>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeSubscribeModal()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="! pendingPlan"
                wire:loading.attr="disabled"
                x-on:click="$wire.confirmSubscribe(pendingPlan.id, selectedMonths)"
            >
                <span wire:loading.remove wire:target="confirmSubscribe">Confirm &amp; subscribe</span>
                <span wire:loading wire:target="confirmSubscribe">Processing…</span>
            </button>
        </div>
    </div>
</x-form-modal>
