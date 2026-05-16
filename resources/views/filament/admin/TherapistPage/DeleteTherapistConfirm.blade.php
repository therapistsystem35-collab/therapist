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
        The therapist profile and their subscriptions will be removed when deletion is allowed.
        If this therapist has patients, appointments, cases, payments, or other clinical records, deletion will be blocked.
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
            <span x-show="!deleteConfirming">Delete therapist</span>
            <span x-show="deleteConfirming" x-cloak>Deleting…</span>
        </button>
    </x-slot>
</x-confirm-modal>
