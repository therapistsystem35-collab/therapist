@php
    $patientName = $patient?->fullName() ?? 'This patient';
@endphp

<x-confirm-modal
    title="Remove patient"
    :subtitle="$patientName.' will be removed from your patient list. This cannot be undone from this panel.'"
    alpine-show="deletePatientModalOpen"
    lock-when="deletePatientSubmitting"
    dialog-id="delete-patient-modal"
>
    @if ($patientHasClinicalData)
        <div style="background:#fef9c3;border:1px solid #fde047;border-radius:8px;padding:12px 14px;margin-bottom:14px">
            <div style="font-size:12px;font-weight:500;color:#854d0e;margin-bottom:4px">
                ⚠ This patient has clinical records
            </div>
            <div style="font-size:12px;color:#92400e;line-height:1.6">
                This patient has cases and/or sessions linked to your account.
                Removing them will not delete these records from the database,
                but you will lose access to them from your panel.
            </div>
        </div>
    @endif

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
            x-bind:disabled="deletePatientSubmitting || deletePatientConfirmText !== 'DELETE'"
            x-on:click="confirmDeletePatient()"
        >
            <span x-show="! deletePatientSubmitting">Remove patient</span>
            <span x-show="deletePatientSubmitting" x-cloak>Removing…</span>
        </button>
    </x-slot>
</x-confirm-modal>
