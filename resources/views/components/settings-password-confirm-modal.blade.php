@props([
    'dialogId' => 'settings-password-confirm',
    'title' => 'Change password?',
    'subtitle' => 'Confirm before updating your account password.',
    'body' => 'Your new password will replace the current one for this account.',
    'hint' => 'You will need to use the new password the next time you sign in.',
    'confirmMethod' => 'confirmPasswordChange',
    'cancelMethod' => 'cancelPasswordChange',
])

<x-confirm-modal
    :title="$title"
    :subtitle="$subtitle"
    alpine-show="passwordConfirmModalOpen"
    lock-when="passwordSaveSubmitting"
    :dialog-id="$dialogId"
>
    <p class="tm-confirm-text">{{ $body }}</p>
    <p class="tm-confirm-hint">{{ $hint }}</p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="passwordSaveSubmitting"
            x-on:click="{{ $cancelMethod }}()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="passwordSaveSubmitting"
            x-on:click="{{ $confirmMethod }}()"
        >
            <x-loading.busy-button
                alpine-busy="passwordSaveSubmitting"
                idle-label="Confirm change"
                busy-label="Changing…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
