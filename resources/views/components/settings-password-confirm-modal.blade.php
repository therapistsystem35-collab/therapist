@props([
    'dialogId' => 'admin-settings-password-confirm',
])

<x-confirm-modal
    title="Change password?"
    subtitle="Confirm before updating your admin account password."
    alpine-show="passwordConfirmModalOpen"
    lock-when="passwordSaveSubmitting"
    :dialog-id="$dialogId"
>
    <p class="tm-confirm-text">
        Your new password will replace the current one for this admin account.
    </p>
    <p class="tm-confirm-hint">You will need to use the new password the next time you sign in.</p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="passwordSaveSubmitting"
            x-on:click="cancelPasswordChange()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="passwordSaveSubmitting"
            x-on:click="confirmPasswordChange()"
        >
            <x-loading.busy-button
                alpine-busy="passwordSaveSubmitting"
                idle-label="Confirm change"
                busy-label="Changing…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
