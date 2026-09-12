@props([
    'dialogId' => 'devices-revoke-confirm',
])

<x-confirm-modal
    title="Log out this device?"
    alpine-show="revokeConfirmModalOpen"
    lock-when="revokeSubmitting"
    :dialog-id="$dialogId"
>
    <p class="tm-confirm-text">
        Log out
        <strong class="tm-confirm-name" x-text="pendingRevokeLabel || 'this device'"></strong>?
    </p>
    <p class="tm-confirm-hint">
        This immediately ends that device's session. It stays logged out until it signs in again,
        and this does not affect your current session.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="revokeSubmitting"
            x-on:click="cancelDeviceRevoke()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="revokeSubmitting"
            x-on:click="confirmDeviceRevoke()"
        >
            <x-loading.busy-button
                alpine-busy="revokeSubmitting"
                idle-label="Log out device"
                busy-label="Logging out…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
