<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="{
            confirmModalOpen: false,
            settingsSaveSubmitting: false,
            pendingSaveAction: null,
            pendingSectionLabel: '',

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
        }"
        x-effect="document.body.style.overflow = confirmModalOpen ? 'hidden' : ''"
    >
        <div class="admin-page-shell__card tm-settings-page">
            <header class="tm-settings-page__header">
                <div>
                    <h1 class="tm-settings-page__title">Settings</h1>
                    <p class="tm-settings-page__subtitle">
                        System-level configuration for general preferences and notifications.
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
                                    <label for="time-zone" class="tm-label">
                                        Time zone <span class="tm-required">*</span>
                                    </label>
                                    <select
                                        id="time-zone"
                                        class="tm-input @error('formGeneral.time_zone') is-invalid @enderror"
                                        required
                                        wire:model.blur="formGeneral.time_zone"
                                    >
                                        <option value="UTC">UTC</option>
                                        <option value="America/New_York">America / New York</option>
                                        <option value="America/Los_Angeles">America / Los Angeles</option>
                                        <option value="America/Chicago">America / Chicago</option>
                                        <option value="Europe/London">Europe / London</option>
                                        <option value="Europe/Paris">Europe / Paris</option>
                                        <option value="Asia/Singapore">Asia / Singapore</option>
                                        <option value="Asia/Dubai">Asia / Dubai</option>
                                        <option value="Asia/Riyadh">Asia / Riyadh</option>
                                        <option value="Asia/Tokyo">Asia / Tokyo</option>
                                        <option value="Australia/Sydney">Australia / Sydney</option>
                                    </select>
                                    @error('formGeneral.time_zone')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="tm-field">
                                    <label for="session-timeout" class="tm-label">
                                        Session timeout (minutes) <span class="tm-required">*</span>
                                    </label>
                                    <input
                                        id="session-timeout"
                                        type="number"
                                        class="tm-input @error('formGeneral.session_timeout') is-invalid @enderror"
                                        inputmode="numeric"
                                        min="{{ $sessionTimeoutMinMinutes }}"
                                        max="{{ $sessionTimeoutMaxMinutes }}"
                                        step="1"
                                        required
                                        wire:model.blur="formGeneral.session_timeout"
                                    />
                                    <p class="tm-field-hint">
                                        Between {{ $sessionTimeoutMinMinutes }} and {{ $sessionTimeoutMaxMinutes }} minutes
                                    </p>
                                    @error('formGeneral.session_timeout')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>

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
    </div>
</x-filament::page>
