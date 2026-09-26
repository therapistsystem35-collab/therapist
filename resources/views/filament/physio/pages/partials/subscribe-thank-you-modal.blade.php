{{-- Pattern A celebration — Livewire owns open state via entangle on the page. --}}
<x-confirm-modal
    title="Thank you!"
    subtitle="Your subscription is active."
    alpine-show="subscribeThankYouOpen"
    alpine-close-method="closeSubscribeThankYouAlpine"
    dialog-id="physio-subscribe-thank-you"
    variant="celebration"
>
    <div class="physio-subscribe-thank-you">
        <div class="physio-subscribe-thank-you__icon" aria-hidden="true">
            <x-heroicon-o-check-circle class="size-12 text-primary" />
        </div>

        <p class="tm-confirm-text">
            Thanks for subscribing to
            <strong class="tm-confirm-name" x-text="subscribeThankYou.planName || 'your plan'"></strong>.
            Your access is ready to use.
        </p>

        <div class="physio-subscribe-summary physio-subscribe-thank-you__summary">
            <div class="physio-subscribe-summary__row">
                <span class="physio-subscribe-summary__label">Plan</span>
                <span class="physio-subscribe-summary__value" x-text="subscribeThankYou.planName"></span>
            </div>
            <div class="physio-subscribe-summary__row">
                <span class="physio-subscribe-summary__label">Billing period</span>
                <span class="physio-subscribe-summary__value" x-text="subscribeThankYou.periodLabel"></span>
            </div>
            <div class="physio-subscribe-summary__row" x-show="subscribeThankYou.totalLabel" x-cloak>
                <span class="physio-subscribe-summary__label">Total paid</span>
                <span
                    class="physio-subscribe-summary__value physio-subscribe-summary__value--price"
                    x-text="subscribeThankYou.totalLabel"
                ></span>
            </div>
            <div class="physio-subscribe-summary__row" x-show="subscribeThankYou.endsAtLabel" x-cloak>
                <span class="physio-subscribe-summary__label">Access until</span>
                <span class="physio-subscribe-summary__value" x-text="subscribeThankYou.endsAtLabel"></span>
            </div>
        </div>

        <p class="tm-confirm-hint">
            Demo checkout completed instantly. A real payment gateway can be connected later — your plan
            limits and renewal date are already applied.
        </p>
    </div>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-on:click="closeSubscribeThankYouAlpine()"
        >
            Continue
        </button>
    </x-slot>
</x-confirm-modal>
