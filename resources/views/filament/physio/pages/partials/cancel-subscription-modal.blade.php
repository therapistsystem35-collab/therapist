<x-form-modal
    title="Cancel subscription"
    subtitle="Please review before confirming."
    alpine-show="cancelModalOpen"
    wire-reset-method="resetCancelSubscriptionModal"
    alpine-close-method="closeCancelModal"
    lock-when="cancelSubmitting"
    dialog-id="physio-cancel-subscription"
>
    <div class="tm-form-body">
        <div class="tm-section">
            <div class="physio-cancel-subscription__warning" role="alert">
                <p class="physio-cancel-subscription__warning-title">What happens when you cancel</p>
                <ul class="physio-cancel-subscription__warning-list">
                    <li>You will lose any remaining days from your current paid subscription period.</li>
                    <li>
                        Your access will continue for
                        <strong>{{ $graceEndsAtLabel }}</strong>
                        (7 days from today) so you can renew or choose another plan.
                    </li>
                    <li>This action cannot be undone.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="cancelSubmitting"
            x-on:click="if (! cancelSubmitting) { closeCancelModal(); }"
        >
            Keep subscription
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="cancelSubmitting"
            x-on:click="
                if (cancelSubmitting) return;
                cancelSubmitting = true;
                $wire.cancelSubscription().finally(() => { cancelSubmitting = false; });
            "
        >
            <x-loading.busy-button
                alpine-busy="cancelSubmitting"
                idle-label="Confirm cancellation"
                busy-label="Cancelling…"
            />
        </button>
    </div>
</x-form-modal>
