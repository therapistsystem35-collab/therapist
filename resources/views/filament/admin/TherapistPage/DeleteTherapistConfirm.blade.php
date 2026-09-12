<x-confirm-modal
    title="Delete therapist"
    subtitle="This action cannot be undone."
    alpine-show="deleteModalOpen"
    lock-when="deleteConfirming"
    dialog-id="delete-therapist"
>
    <p class="tm-confirm-text">
        Are you sure you want to delete
        <strong class="tm-confirm-name" x-text="pendingDeleteTherapistName || 'this therapist'"></strong>?
    </p>
    <p class="tm-confirm-hint">
        The therapist profile, subscriptions, and all related records will be permanently removed when deletion is allowed.
        Deletion is blocked while this therapist has active linked patients.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="deleteConfirming"
            x-on:click="closeDeleteModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="deleteConfirming"
            x-on:click="confirmDeleteTherapist()"
        >
            <x-loading.busy-button
                alpine-busy="deleteConfirming"
                idle-label="Delete therapist"
                busy-label="Deleting…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
