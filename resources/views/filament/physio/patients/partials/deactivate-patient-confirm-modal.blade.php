<x-confirm-modal
    title="Mark patient as inactive?"
    subtitle="Patient records stay intact and can be reactivated later."
    alpine-show="deactivateModalOpen"
    lock-when="deactivateSubmitting"
    dialog-id="deactivate-patient-modal"
>
    <p class="tm-confirm-text">
        This patient will be marked as inactive. Their records remain fully intact
        and you can reactivate them at any time.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="deactivateSubmitting"
            x-on:click="closeDeactivatePatientModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="deactivateSubmitting"
            x-on:click="confirmDeactivatePatient()"
        >
            <x-loading.busy-button
                alpine-busy="deactivateSubmitting"
                idle-label="Mark as inactive"
                busy-label="Processing…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
