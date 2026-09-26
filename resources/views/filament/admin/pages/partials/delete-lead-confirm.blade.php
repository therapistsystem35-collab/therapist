<x-confirm-modal
    title="Delete lead?"
    subtitle="Remove this outreach record permanently."
    alpine-show="deleteModalOpen"
    lock-when="leadDeleteSubmitting"
    dialog-id="delete-lead-modal"
    alpine-close-method="closeDeleteLeadModal"
>
    <p class="tm-confirm-text">
        Are you sure you want to delete
        <strong class="tm-confirm-name" x-text="pendingDeleteLeadName || 'this lead'"></strong>?
    </p>
    <p class="tm-confirm-hint">
        This only removes the lead record. It does not affect any therapist account.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="leadDeleteSubmitting"
            x-on:click="closeDeleteLeadModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="leadDeleteSubmitting"
            x-on:click="confirmDeleteLead()"
        >
            <x-loading.busy-button
                alpine-busy="leadDeleteSubmitting"
                idle-label="Delete lead"
                busy-label="Deleting…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
