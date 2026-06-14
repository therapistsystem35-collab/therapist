<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    @include('filament.shared.loading-assets')

    <div
        class="admin-page-shell"
        x-data="{
            confirmModalOpen: false,
            settingsSaveSubmitting: false,
            pendingSaveAction: null,
            pendingSectionLabel: '',
            passwordConfirmModalOpen: false,
            passwordSaveSubmitting: false,

            requestSettingsSave(action, label, formEl = null) {
                if (formEl && ! formEl.reportValidity()) {
                    return;
                }
                this.pendingSaveAction = action;
                this.pendingSectionLabel = label;
                this.confirmModalOpen = true;
            },
            cancelSettingsSave() {
                if (this.settingsSaveSubmitting) {
                    return;
                }
                this.confirmModalOpen = false;
                this.pendingSaveAction = null;
                this.pendingSectionLabel = '';
            },
            confirmSettingsSave() {
                if (this.settingsSaveSubmitting || ! this.pendingSaveAction) {
                    return;
                }
                this.settingsSaveSubmitting = true;
                $wire[this.pendingSaveAction]()
                    .catch(() => {})
                    .finally(() => {
                        this.settingsSaveSubmitting = false;
                        this.confirmModalOpen = false;
                        this.pendingSaveAction = null;
                        this.pendingSectionLabel = '';
                    });
            },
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
                $wire.savePassword()
                    .catch(() => {})
                    .finally(() => {
                        this.passwordSaveSubmitting = false;
                        this.passwordConfirmModalOpen = false;
                    });
            },
        }"
        x-on:close-admin-password-confirm-modal.window="passwordConfirmModalOpen = false"
        x-effect="document.body.style.overflow = ( confirmModalOpen || passwordConfirmModalOpen) ? 'hidden' : ''"
    >
        <div class="admin-page-shell__card tm-settings-page">
            <header class="tm-settings-page__header">
                <div>
                    <h1 class="tm-settings-page__title">Settings</h1>
                    <p class="tm-settings-page__subtitle">
                        System-level configuration, notifications, and account security for your admin profile.
                    </p>
                </div>
            </header>

            <section class="tm-settings-grid" aria-label="Settings sections">
                <div class="tm-settings-column">
                    {{-- General Settings --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">General Settings</h2>
                        </header>

                        <form
                            class="tm-settings-card__body"
                            x-on:submit.prevent="requestSettingsSave('saveGeneral', 'General Settings', $el)"
                        >
                            <div class="tm-grid">
                                <div class="tm-field">
                                    <span class="tm-label">Maintenance mode</span>
                                    <label class="tm-toggle" for="maintenance-mode">
                                        <input id="maintenance-mode" type="checkbox" wire:model.live="formGeneral.maintenance_mode" />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">Enable</span>
                                    </label>
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="submit" class="tm-btn tm-btn--primary">Save</button>
                            </div>
                        </form>
                    </article>

                    {{-- Account password --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Account password</h2>
                        </header>

                        <form
                            class="tm-settings-card__body"
                            x-on:submit.prevent="requestPasswordChange($el)"
                        >
                            <div class="tm-grid">
                                <div class="tm-field">
                                    <label for="admin-new-password" class="tm-label">
                                        New password <span class="tm-required">*</span>
                                    </label>
                                    <input
                                        id="admin-new-password"
                                        type="password"
                                        class="tm-input @error('formPassword.password') is-invalid @enderror"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        wire:model.blur="formPassword.password"
                                    />
                                    @error('formPassword.password')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="tm-field">
                                    <label for="admin-confirm-password" class="tm-label">
                                        Confirm password <span class="tm-required">*</span>
                                    </label>
                                    <input
                                        id="admin-confirm-password"
                                        type="password"
                                        class="tm-input @error('formPassword.confirm_password') is-invalid @enderror"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        wire:model.blur="formPassword.confirm_password"
                                    />
                                    @error('formPassword.confirm_password')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="submit" class="tm-btn tm-btn--primary">Change password</button>
                            </div>
                        </form>
                    </article>
                </div>

                <div class="tm-settings-column">
                    {{-- Notifications --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Notifications</h2>
                        </header>

                        <form
                            class="tm-settings-card__body"
                            x-on:submit.prevent
                        >
                            <div class="tm-grid">
                                <div class="tm-field">
                                    <span class="tm-label">Payment reminders</span>
                                    <label class="tm-toggle" for="notif-payment">
                                        <input
                                            id="notif-payment"
                                            type="checkbox"
                                            wire:model.live="formNotifications.payment_reminder"
                                            disabled
                                        />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">Coming soon</span>
                                    </label>
                                </div>

                                <div class="tm-field">
                                    <span class="tm-label">Expiry reminders</span>
                                    <label class="tm-toggle" for="notif-expiry">
                                        <input
                                            id="notif-expiry"
                                            type="checkbox"
                                            wire:model.live="formNotifications.expiry_reminders"
                                            disabled
                                        />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">Coming soon</span>
                                    </label>
                                </div>

                                <div class="tm-field tm-field--full">
                                    <span class="tm-label">Verification updates</span>
                                    <label class="tm-toggle" for="notif-verification">
                                        <input id="notif-verification" type="checkbox" disabled />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">Coming soon</span>
                                    </label>
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="button" class="tm-btn tm-btn--primary" disabled>Save</button>
                            </div>
                        </form>
                    </article>
                </div>
            </section>
        </div>

        <x-settings-save-confirm-modal
            dialog-id="admin-settings-save-confirm"
            hint="These values will be persisted to the admin settings record. You can change them again at any time."
        />

        <x-settings-password-confirm-modal dialog-id="admin-settings-password-confirm" />
    </div>
</x-filament::page>
