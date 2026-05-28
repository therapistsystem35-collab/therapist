<x-confirm-modal
    title="Mark patient as active?"
    subtitle="Restore this patient to your active list."
    alpine-show="reactivateModalOpen"
    lock-when="reactivateSubmitting"
    dialog-id="reactivate-patient-modal"
>
    <p class="tm-confirm-text">
        This patient will be marked as active again.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="reactivateSubmitting"
            x-on:click="closeReactivatePatientModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="reactivateSubmitting"
            x-on:click="confirmReactivatePatient()"
        >
            <span x-show="! reactivateSubmitting">Mark as active</span>
            <span x-show="reactivateSubmitting" x-cloak>Processing…</span>
        </button>
    </x-slot>
</x-confirm-modal>
