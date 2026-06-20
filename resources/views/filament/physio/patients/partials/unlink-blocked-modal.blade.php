<x-confirm-modal
    title="Cannot remove patient"
    :subtitle="$unlinkBlockedMessage !== '' ? $unlinkBlockedMessage : 'This patient has clinical records linked to your practice and cannot be removed.'"
    alpine-show="unlinkBlockedModalOpen"
    dialog-id="unlink-blocked-modal"
>
    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="unlinkBlockedModalOpen = false; $wire.closeUnlinkBlockedModal()"
        >
            Close
        </button>
    </x-slot>
</x-confirm-modal>
