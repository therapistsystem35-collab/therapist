{{-- Thank-you is server-driven (opens after confirmSubscribe). Livewire owns visibility. --}}
<div
    @class(['tm-overlay', 'is-open' => $subscribeThankYouOpen])
    role="dialog"
    aria-modal="true"
    aria-labelledby="physio-subscribe-thank-you-title"
    wire:key="subscribe-thank-you-{{ $subscribeThankYouOpen ? 'open' : 'closed' }}"
    x-on:click.self="$wire.closeSubscribeThankYou()"
    @if ($subscribeThankYouOpen)
        x-on:keydown.escape.window="$wire.closeSubscribeThankYou()"
    @endif
>
    <div class="tm-modal tm-modal--confirm" wire:click.stop x-on:click.stop>
        <div class="tm-modal__header">
            <div>
                <h2 id="physio-subscribe-thank-you-title" class="tm-modal__title">Thank you!</h2>
                <p class="tm-modal__subtitle">Your subscription is active.</p>
            </div>
            <button
                type="button"
                class="tm-modal__close"
                wire:click="closeSubscribeThankYou"
                aria-label="Close"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="tm-confirm-body">
            <div class="physio-subscribe-thank-you">
                <div class="physio-subscribe-thank-you__icon" aria-hidden="true">
                    <x-heroicon-o-check-circle class="size-12 text-primary" />
                </div>

                <p class="tm-confirm-text">
                    Thanks for subscribing to
                    <strong class="tm-confirm-name">{{ $subscribeThankYou['planName'] !== '' ? $subscribeThankYou['planName'] : 'your plan' }}</strong>.
                    Your access is ready to use.
                </p>

                <div class="physio-subscribe-summary physio-subscribe-thank-you__summary">
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Plan</span>
                        <span class="physio-subscribe-summary__value">{{ $subscribeThankYou['planName'] }}</span>
                    </div>
                    <div class="physio-subscribe-summary__row">
                        <span class="physio-subscribe-summary__label">Billing period</span>
                        <span class="physio-subscribe-summary__value">{{ $subscribeThankYou['periodLabel'] }}</span>
                    </div>
                    @if ($subscribeThankYou['totalLabel'] !== '')
                        <div class="physio-subscribe-summary__row">
                            <span class="physio-subscribe-summary__label">Total paid</span>
                            <span class="physio-subscribe-summary__value physio-subscribe-summary__value--price">{{ $subscribeThankYou['totalLabel'] }}</span>
                        </div>
                    @endif
                    @if ($subscribeThankYou['endsAtLabel'] !== '')
                        <div class="physio-subscribe-summary__row">
                            <span class="physio-subscribe-summary__label">Access until</span>
                            <span class="physio-subscribe-summary__value">{{ $subscribeThankYou['endsAtLabel'] }}</span>
                        </div>
                    @endif
                </div>

                <p class="tm-confirm-hint">
                    Demo checkout completed instantly. A real payment gateway can be connected later — your plan
                    limits and renewal date are already applied.
                </p>
            </div>
        </div>

        <div class="tm-footer tm-footer--confirm">
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                wire:click="closeSubscribeThankYou"
            >
                Continue
            </button>
        </div>
    </div>
</div>
