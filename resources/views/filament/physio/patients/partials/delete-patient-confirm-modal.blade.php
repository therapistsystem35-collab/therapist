<x-confirm-modal
    title="Delete patient"
    subtitle="This action cannot be undone."
    alpine-show="deletePatientModalOpen"
    lock-when="deletePatientSubmitting"
    dialog-id="delete-patient-modal"
>
    <p class="tm-confirm-text">
        This will remove the patient from your records.
        Type <strong class="tm-required">DELETE</strong> to confirm.
    </p>

    <div class="tm-field" style="margin-top: 0.75rem;">
        <label for="delete-patient-confirm-input" class="tm-label">Confirmation</label>
        <input
            id="delete-patient-confirm-input"
            type="text"
            x-model="deletePatientConfirmText"
            class="tm-input"
            placeholder="Type DELETE here"
            autocomplete="off"
            x-bind:disabled="deletePatientSubmitting"
            style="font-family: ui-monospace, monospace; letter-spacing: 0.05em;"
        >
    </div>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="deletePatientSubmitting"
            x-on:click="closeDeletePatientModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="deletePatientSubmitting || deletePatientConfirmText !== 'DELETE'"
            x-on:click="confirmDeletePatient()"
        >
            <span x-show="! deletePatientSubmitting">Delete patient</span>
            <span x-show="deletePatientSubmitting" x-cloak>Deleting…</span>
        </button>
    </x-slot>
</x-confirm-modal>
