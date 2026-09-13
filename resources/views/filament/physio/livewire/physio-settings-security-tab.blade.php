<div
    class="physio-settings-security-island"
    x-data="{
        passwordConfirmModalOpen: false,
        passwordSaveSubmitting: false,
        requestPasswordChange(formEl) {
            if (formEl && ! formEl.reportValidity()) {
                return;
            }
            this.passwordConfirmModalOpen = true;
        },
        cancelPasswordChange() {
            if (this.passwordSaveSubmitting) {
                return;
            }
            this.passwordConfirmModalOpen = false;
        },
        confirmPasswordChange() {
            if (this.passwordSaveSubmitting) {
                return;
            }
            this.passwordSaveSubmitting = true;
            $wire.saveSecurity()
                .catch(() => {})
                .finally(() => {
                    this.passwordSaveSubmitting = false;
                    this.passwordConfirmModalOpen = false;
                });
        },
    }"
    x-on:close-physio-password-confirm-modal.window="passwordConfirmModalOpen = false"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('physio-settings-security', passwordConfirmModalOpen)"
>
    @include('filament.physio.pages.settings.partials.security-panel')

    <x-settings-password-confirm-modal
        dialog-id="physio-settings-password-confirm"
        body="Your new password will replace the current one for this therapist account."
    />
</div>
