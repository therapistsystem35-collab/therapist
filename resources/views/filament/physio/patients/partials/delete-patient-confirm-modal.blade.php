@php
    $patientName = \App\Domains\Patients\Presenters\PatientPresenter::fullName($patient) ?: 'This patient';
@endphp

<x-confirm-modal
    title="Remove from your list"
    :subtitle="$patientName.' will be removed from your patient list. Their account and records with other therapists are not affected.'"
    alpine-show="deletePatientModalOpen"
    lock-when="deletePatientSubmitting"
    dialog-id="delete-patient-modal"
>
    <p class="tm-confirm-text">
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
            x-bind:disabled="deletePatientSubmitting || normalizedDeletePatientConfirmText() !== 'DELETE'"
            x-on:click="confirmDeletePatient()"
        >
            <x-loading.busy-button
                alpine-busy="deletePatientSubmitting"
                idle-label="Remove from list"
                busy-label="Removing…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
