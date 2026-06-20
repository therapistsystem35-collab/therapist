<x-confirm-modal
    title="End guardian access?"
    :subtitle="$this->guardianHandoffConfirmMessage"
    alpine-show="guardianHandoffModalOpen"
    lock-when="guardianHandoffSubmitting"
    dialog-id="guardian-handoff-modal"
>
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
            <span x-show="! guardianHandoffSubmitting">Confirm</span>
            <span x-show="guardianHandoffSubmitting" x-cloak>Saving…</span>
        </button>
    </x-slot>
</x-confirm-modal>
