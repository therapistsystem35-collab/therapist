<x-confirm-modal
    title="Remove quota increase"
    subtitle="This will lower the therapist's limit."
    alpine-show="removeQuotaLimitModalOpen"
    lock-when="removeQuotaLimitSubmitting"
    dialog-id="remove-quota-limit"
>
    <p class="tm-confirm-text">
        Are you sure you want to remove
        <strong class="tm-confirm-name" x-text="pendingRemoveQuotaLimitLabel || 'this quota increase'"></strong>?
    </p>
    <p class="tm-confirm-hint">
        Removal is blocked if the therapist&apos;s current usage would exceed the reduced limit.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="removeQuotaLimitSubmitting"
            x-on:click="closeRemoveQuotaLimitModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="removeQuotaLimitSubmitting"
            x-on:click="confirmRemoveQuotaLimit()"
        >
            <x-loading.busy-button
                alpine-busy="removeQuotaLimitSubmitting"
                idle-label="Remove increase"
                busy-label="Removing…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
