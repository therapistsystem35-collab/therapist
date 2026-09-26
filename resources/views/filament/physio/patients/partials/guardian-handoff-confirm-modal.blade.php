<x-confirm-modal
    title="Transfer portal access to patient?"
    :subtitle="$this->guardianHandoffConfirmMessage"
    alpine-show="guardianHandoffModalOpen"
    lock-when="guardianHandoffSubmitting"
    dialog-id="guardian-handoff-modal"
>
    <p class="tm-confirm-text">
        Guardian <strong class="tm-confirm-name">{{ $this->guardianHandoffGuardianName }}</strong>
        ({{ $this->guardianHandoffRelationship }}) will lose portal access to this patient.
    </p>
    <p class="tm-confirm-text">
        <strong class="tm-confirm-name">{{ $this->guardianHandoffPatientName }}</strong>
        will sign in with their own phone number instead.
    </p>
    <p class="tm-confirm-hint">
        The guardian relationship stays on file. Only portal login changes until the patient claims their account.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="guardianHandoffSubmitting"
            x-on:click="closeGuardianHandoffModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="guardianHandoffSubmitting"
            x-on:click="confirmGuardianHandoff()"
        >
            <x-loading.busy-button
                alpine-busy="guardianHandoffSubmitting"
                idle-label="Confirm transfer"
                busy-label="Saving…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
