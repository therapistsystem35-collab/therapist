<div>
    @if ($open)
        <div
            class="tm-overlay is-open"
            role="dialog"
            aria-modal="true"
            aria-labelledby="physio-expiry-notice-title"
            wire:key="physio-expiry-notice-open"
            wire:click.self="dismiss"
        >
            <div class="tm-modal tm-modal--confirm" wire:click.stop x-on:click.stop>
                <div class="tm-modal__header">
                    <div>
                        <h2 id="physio-expiry-notice-title" class="tm-modal__title">
                            @if ($showPlanGrace && $showAiExpiry)
                                Subscription &amp; add-on notice
                            @elseif ($showPlanGrace)
                                Plan expired
                            @else
                                AI Assistant expired
                            @endif
                        </h2>
                        <p class="tm-modal__subtitle">Action required on your account</p>
                    </div>
                    <button
                        type="button"
                        class="tm-modal__close"
                        wire:click="dismiss"
                        aria-label="Close"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M18 6 6 18M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="tm-confirm-body">
                    @if ($showPlanGrace)
                        <p class="tm-confirm-text">
                            Your plan has expired. Resubscribe within
                            <strong>{{ $planGraceDaysRemaining === 1 ? '1 day' : $planGraceDaysRemaining.' days' }}</strong>
                            to avoid losing access to the physio panel.
                        </p>
                    @endif

                    @if ($showAiExpiry)
                        <p class="tm-confirm-text {{ $showPlanGrace ? 'mt-3' : '' }}">
                            Your AI chat has expired — renew to continue using it.
                        </p>
                    @endif
                </div>

                <div class="tm-footer tm-footer--confirm">
                    <button type="button" class="tm-btn tm-btn--cancel" wire:click="dismiss">
                        Dismiss
                    </button>
                    @if ($showPlanGrace)
                        <a href="{{ $subscriptionPath }}" class="tm-btn tm-btn--primary" wire:navigate wire:click="dismiss">
                            View plans
                        </a>
                    @elseif ($showAiExpiry)
                        <a href="{{ $billingPath }}" class="tm-btn tm-btn--primary" wire:navigate wire:click="dismiss">
                            Renew AI Assistant
                        </a>
                    @endif
                    @if ($showPlanGrace && $showAiExpiry)
                        <a href="{{ $billingPath }}" class="tm-btn tm-btn--secondary" wire:navigate wire:click="dismiss">
                            Renew AI Assistant
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
