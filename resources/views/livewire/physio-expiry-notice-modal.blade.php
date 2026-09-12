<div
    x-data="{
        open: @entangle('open').live,
    }"
>
    <x-confirm-modal
        title="Plan expired"
        subtitle="Action required on your account"
        alpine-show="open"
        alpine-close-method="$wire.dismiss()"
        dialog-id="physio-expiry-notice"
        variant="alert"
    >
        @if ($showPlanGrace)
            <p class="tm-confirm-text">
                Your plan has expired. Resubscribe within
                <strong>{{ $planGraceDaysRemaining === 1 ? '1 day' : $planGraceDaysRemaining.' days' }}</strong>
                to avoid losing access to the physio panel.
            </p>
        @endif

        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" wire:click="dismiss">
                Dismiss
            </button>
            <button type="button" class="tm-btn tm-btn--primary" wire:click="goToSubscription">
                Go to Subscription
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
