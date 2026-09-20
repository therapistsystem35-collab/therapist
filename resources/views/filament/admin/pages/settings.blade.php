<x-filament::page>

    <div
        class="tm-settings-page"
        x-data="{
            confirmModalOpen: false,
            settingsSaveSubmitting: false,
            pendingSaveAction: null,
            pendingSectionLabel: '',
            passwordConfirmModalOpen: false,
            passwordSaveSubmitting: false,
            backupConfirmModalOpen: false,
            backupDownloadSubmitting: false,
            importAllSubmitting: false,
            importRangeModalOpen: false,
            importRangeSubmitting: false,
            backfillImagesSubmitting: false,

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
            requestBackupDownload() {
                this.backupConfirmModalOpen = true;
            },
            cancelBackupDownload() {
                if (this.backupDownloadSubmitting) {
                    return;
                }
                this.backupConfirmModalOpen = false;
            },
            confirmBackupDownload() {
                if (this.backupDownloadSubmitting) {
                    return;
                }
                this.backupDownloadSubmitting = true;
                $wire.downloadDatabaseBackup()
                    .catch(() => {})
                    .finally(() => {
                        this.backupDownloadSubmitting = false;
                        this.backupConfirmModalOpen = false;
                    });
            },
            openImportRangeModal() {
                this.importRangeModalOpen = true;
            },
            closeImportRangeModal() {
                if (this.importRangeSubmitting) {
                    return;
                }
                this.importRangeModalOpen = false;
                $wire.resetImportRangeForm();
            },
            submitImportAll() {
                if (this.importAllSubmitting) {
                    return;
                }
                this.importAllSubmitting = true;
                $wire.importExerciseLibrary()
                    .catch(() => {})
                    .finally(() => {
                        this.importAllSubmitting = false;
                    });
            },
            submitImportRange(formEl) {
                if (this.importRangeSubmitting) {
                    return;
                }
                if (formEl && ! formEl.reportValidity()) {
                    return;
                }
                this.importRangeSubmitting = true;
                $wire.importExerciseLibraryRange()
                    .catch(() => {})
                    .finally(() => {
                        this.importRangeSubmitting = false;
                    });
            },
            submitBackfillImages() {
                if (this.backfillImagesSubmitting) {
                    return;
                }
                this.backfillImagesSubmitting = true;
                $wire.backfillExerciseLibraryImages()
                    .catch(() => {})
                    .finally(() => {
                        this.backfillImagesSubmitting = false;
                    });
            },
        }"
        x-on:close-admin-password-confirm-modal.window="passwordConfirmModalOpen = false"
        x-on:close-admin-exercise-import-range-modal.window="importRangeModalOpen = false"
        x-effect="document.body.style.overflow = ( confirmModalOpen || passwordConfirmModalOpen || backupConfirmModalOpen || importRangeModalOpen) ? 'hidden' : ''"
    >
            <x-ui.admin-page-header
                title="Settings"
                subtitle="System-level configuration, notifications, and account security for your admin profile."
            />

            @php
                $exerciseQueueActive = (bool) ($exerciseLibraryQueueProgress['active'] ?? false);
                $exerciseQueuePercent = (int) ($exerciseLibraryQueueProgress['percent'] ?? 0);
                $exerciseQueueProcessed = (int) ($exerciseLibraryQueueProgress['processed'] ?? 0);
                $exerciseQueueTotal = (int) ($exerciseLibraryQueueProgress['total'] ?? 0);
                $exerciseQueueLabel = (string) ($exerciseLibraryQueueProgress['label'] ?? '');
            @endphp

            @if ($exerciseQueueActive)
                <div
                    class="tm-settings-queue-progress"
                    wire:key="exercise-library-queue-progress"
                    wire:poll.2s.keep-alive="refreshExerciseLibraryQueueProgress"
                    role="status"
                    aria-live="polite"
                    aria-label="{{ $exerciseQueueLabel }} progress"
                >
                    <div class="tm-settings-queue-progress__meta">
                        <span class="tm-settings-queue-progress__label">{{ $exerciseQueueLabel }}</span>
                        <span class="tm-settings-queue-progress__stats">
                            <strong class="tm-settings-queue-progress__percent">{{ $exerciseQueuePercent }}%</strong>
                            @if ($exerciseQueueTotal > 0)
                                — {{ $exerciseQueueProcessed }}/{{ $exerciseQueueTotal }} jobs
                            @endif
                        </span>
                    </div>
                    <div class="tm-settings-queue-progress__track">
                        <div
                            class="tm-settings-queue-progress__fill tm-settings-queue-progress__fill--active"
                            style="width: {{ $exerciseQueuePercent }}%;"
                        ></div>
                    </div>
                </div>
            @endif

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
                                        <span class="tm-toggle__text">
                                            {{ data_get($this, 'formGeneral.maintenance_mode') ? 'On' : 'Off' }}
                                        </span>
                                    </label>
                                </div>

                                <div class="tm-field">
                                    <span class="tm-label">Plans purchasing</span>
                                    <label class="tm-toggle" for="plans-purchase-enabled">
                                        <input id="plans-purchase-enabled" type="checkbox" wire:model.live="formGeneral.plans_purchase_enabled" />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">
                                            {{ data_get($this, 'formGeneral.plans_purchase_enabled') ? 'On' : 'Off' }}
                                        </span>
                                    </label>
                                </div>

                                <div class="tm-field">
                                    <span class="tm-label">Show waiting list on homepage</span>
                                    <label class="tm-toggle" for="waiting-list-enabled">
                                        <input id="waiting-list-enabled" type="checkbox" wire:model.live="formGeneral.waiting_list_enabled" />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">
                                            {{ data_get($this, 'formGeneral.waiting_list_enabled') ? 'On' : 'Off' }}
                                        </span>
                                    </label>
                                </div>

                                <div class="tm-field">
                                    <span class="tm-label">WhatsApp Reminders &amp; Activation Messages</span>
                                    <label class="tm-toggle" for="whatsapp-reminders-enabled">
                                        <input id="whatsapp-reminders-enabled" type="checkbox" wire:model.live="formGeneral.whatsapp_reminders_enabled" />
                                        <span class="tm-toggle__track" aria-hidden="true"></span>
                                        <span class="tm-toggle__text">
                                            {{ data_get($this, 'formGeneral.whatsapp_reminders_enabled') ? 'On' : 'Off' }}
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save</span>
                                </button>
                            </div>
                        </form>
                    </article>

                    {{-- Profile --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Profile</h2>
                        </header>

                        <form
                            class="tm-settings-card__body"
                            x-on:submit.prevent="requestSettingsSave('saveProfile', 'Profile', $el)"
                        >
                            <div class="tm-grid">
                                <div class="tm-field">
                                    <label for="admin-profile-email" class="tm-label">
                                        Email <span class="tm-required">*</span>
                                    </label>
                                    <input
                                        id="admin-profile-email"
                                        type="email"
                                        class="tm-input @error('formProfile.email') is-invalid @enderror"
                                        required
                                        maxlength="255"
                                        autocomplete="email"
                                        wire:model.blur="formProfile.email"
                                    />
                                    @error('formProfile.email')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="tm-field">
                                    <label for="admin-profile-phone" class="tm-label">
                                        Phone Number <span class="tm-required">*</span>
                                    </label>
                                    <x-phone-country-input
                                        id="admin-profile-phone"
                                        model="formProfile.phone"
                                        :value="$formProfile['phone'] ?? ''"
                                        class="tm-input @error('formProfile.phone') is-invalid @enderror"
                                        blur
                                    />
                                    @error('formProfile.phone')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save</span>
                                </button>
                            </div>
                        </form>

                        <form
                            class="tm-settings-card__body"
                            x-on:submit.prevent="requestPasswordChange($el)"
                        >
                            <div class="tm-grid">
                                <div class="tm-field">
                                    <label for="admin-new-password" class="tm-label">
                                        New password <span class="tm-required">*</span>
                                    </label>
                                    <div class="tm-input-wrap" x-data="{ show: false }">
                                        <input
                                            id="admin-new-password"
                                            x-bind:type="show ? 'text' : 'password'"
                                            class="tm-input tm-input--password @error('formPassword.password') is-invalid @enderror"
                                            required
                                            minlength="8"
                                            autocomplete="new-password"
                                            wire:model.blur="formPassword.password"
                                        />
                                        <button
                                            type="button"
                                            class="tm-input-toggle"
                                            x-on:click="show = !show"
                                            x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                                            x-bind:aria-pressed="show.toString()"
                                            tabindex="-1"
                                        >
                                            <svg x-show="!show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                            </svg>
                                            <svg x-show="show" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                            </svg>
                                        </button>
                                    </div>
                                    @error('formPassword.password')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="tm-field">
                                    <label for="admin-confirm-password" class="tm-label">
                                        Confirm password <span class="tm-required">*</span>
                                    </label>
                                    <div class="tm-input-wrap" x-data="{ show: false }">
                                        <input
                                            id="admin-confirm-password"
                                            x-bind:type="show ? 'text' : 'password'"
                                            class="tm-input tm-input--password @error('formPassword.confirm_password') is-invalid @enderror"
                                            required
                                            minlength="8"
                                            autocomplete="new-password"
                                            wire:model.blur="formPassword.confirm_password"
                                        />
                                        <button
                                            type="button"
                                            class="tm-input-toggle"
                                            x-on:click="show = !show"
                                            x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                                            x-bind:aria-pressed="show.toString()"
                                            tabindex="-1"
                                        >
                                            <svg x-show="!show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                            </svg>
                                            <svg x-show="show" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                            </svg>
                                        </button>
                                    </div>
                                    @error('formPassword.confirm_password')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Change password</span>
                                </button>
                            </div>
                        </form>
                    </article>

                    {{-- Data export (manual encrypted DB backup) --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Data export</h2>
                        </header>

                        <div class="tm-settings-card__body">
                            <p class="tm-settings-card__subtitle">
                                Download an encrypted PostgreSQL backup to your computer. The file is
                                generated on demand and is not stored on the server or uploaded to R2.
                                You will need the backup encryption passphrase to decrypt it.
                            </p>

                            <div class="tm-settings-card__actions">
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                                    x-on:click="requestBackupDownload()"
                                    x-bind:disabled="backupDownloadSubmitting"
                                >
                                    <span class="pcd-btn__label">Download database backup</span>
                                </button>
                            </div>
                        </div>
                    </article>

                    {{-- Exercise library import --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Exercise library import</h2>
                        </header>

                        <div class="tm-settings-card__body">
                            <p class="tm-settings-card__subtitle">
                                Import Admin Library exercises from
                                <code>public/data/exercises/exercises.xlsx</code>
                                and attach matching animated WebP covers. Already imported Excel ids are skipped.
                                Use Attach missing images if covers failed during a prior import.
                            </p>

                            <div class="tm-settings-card__actions">
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                                    x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $exerciseQueueActive ? 'true' : 'false' }}"
                                    x-on:click="submitImportAll()"
                                >
                                    <x-loading.busy-button
                                        alpine-busy="importAllSubmitting"
                                        idle-label="Import all"
                                        busy-label="Queuing…"
                                    />
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $exerciseQueueActive ? 'true' : 'false' }}"
                                    x-on:click="openImportRangeModal()"
                                >
                                    <span class="pcd-btn__label">Import range</span>
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $exerciseQueueActive ? 'true' : 'false' }}"
                                    x-on:click="submitBackfillImages()"
                                >
                                    <x-loading.busy-button
                                        alpine-busy="backfillImagesSubmitting"
                                        idle-label="Attach missing images"
                                        busy-label="Queuing…"
                                    />
                                </button>
                            </div>
                        </div>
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
                                <button type="button" class="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled>
                                    <span class="pcd-btn__label">Save</span>
                                </button>
                            </div>
                        </form>
                    </article>

                    {{-- Activation limits --}}
                    <article class="tm-settings-card">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Activation limits</h2>
                        </header>

                        <form
                            class="tm-settings-card__body"
                            x-on:submit.prevent="requestSettingsSave('saveActivationLimits', 'Activation limits', $el)"
                        >
                            <div class="tm-grid">
                                <div class="tm-field">
                                    <label for="activation-sender-limit" class="tm-label">
                                        Per therapist per hour <span class="tm-required">*</span>
                                    </label>
                                    <input
                                        id="activation-sender-limit"
                                        type="number"
                                        class="tm-input @error('formActivationLimits.activation_sends_per_therapist_per_hour') is-invalid @enderror"
                                        min="1"
                                        step="1"
                                        required
                                        inputmode="numeric"
                                        wire:model.blur="formActivationLimits.activation_sends_per_therapist_per_hour"
                                    />
                                    @error('formActivationLimits.activation_sends_per_therapist_per_hour')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="tm-field">
                                    <label for="activation-patient-limit" class="tm-label">
                                        Per patient per 15 minutes <span class="tm-required">*</span>
                                    </label>
                                    <input
                                        id="activation-patient-limit"
                                        type="number"
                                        class="tm-input @error('formActivationLimits.activation_sends_per_patient_per_15min') is-invalid @enderror"
                                        min="1"
                                        step="1"
                                        required
                                        inputmode="numeric"
                                        wire:model.blur="formActivationLimits.activation_sends_per_patient_per_15min"
                                    />
                                    @error('formActivationLimits.activation_sends_per_patient_per_15min')
                                        <span class="tm-error">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>

                            <div class="tm-settings-card__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save</span>
                                </button>
                            </div>
                        </form>
                    </article>
                </div>
            </section>

        <x-settings-save-confirm-modal
            dialog-id="admin-settings-save-confirm"
            hint="These values will be persisted to the admin settings record. You can change them again at any time."
        />

        <x-settings-password-confirm-modal dialog-id="admin-settings-password-confirm" />

        <x-confirm-modal
            title="Download database backup?"
            alpine-show="backupConfirmModalOpen"
            lock-when="backupDownloadSubmitting"
            dialog-id="admin-settings-backup-confirm"
        >
            <p class="tm-confirm-text">
                Generate an encrypted database backup and download it to your computer?
            </p>
            <p class="tm-confirm-hint">
                The file is not stored on the server or uploaded to R2. You will need the backup
                encryption passphrase to open it.
            </p>

            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="backupDownloadSubmitting"
                    x-on:click="cancelBackupDownload()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="backupDownloadSubmitting"
                    x-on:click="confirmBackupDownload()"
                >
                    <x-loading.busy-button
                        alpine-busy="backupDownloadSubmitting"
                        idle-label="Download backup"
                        busy-label="Preparing…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>

        <x-form-modal
            title="Import exercise range"
            subtitle="Use Excel exerciseId values (not backend ids). Matching WebP covers are attached automatically."
            alpine-show="importRangeModalOpen"
            wire-reset-method="resetImportRangeForm"
            alpine-close-method="closeImportRangeModal"
            lock-when="importRangeSubmitting"
            dialog-id="admin-exercise-import-range"
        >
            <form
                id="admin-exercise-import-range-form"
                x-on:submit.prevent="submitImportRange($el)"
            >
                <fieldset class="tm-form-body" x-bind:disabled="importRangeSubmitting">
                    <div class="tm-grid">
                        <div class="tm-field">
                            <label for="admin-import-from-source-id" class="tm-label">
                                From exercise id <span class="tm-required">*</span>
                            </label>
                            <input
                                id="admin-import-from-source-id"
                                type="number"
                                min="1"
                                step="1"
                                required
                                inputmode="numeric"
                                class="tm-input @error('formImportRange.from_source_id') is-invalid @enderror"
                                wire:model.blur="formImportRange.from_source_id"
                            />
                            @error('formImportRange.from_source_id')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="admin-import-to-source-id" class="tm-label">
                                To exercise id <span class="tm-required">*</span>
                            </label>
                            <input
                                id="admin-import-to-source-id"
                                type="number"
                                min="1"
                                step="1"
                                required
                                inputmode="numeric"
                                class="tm-input @error('formImportRange.to_source_id') is-invalid @enderror"
                                wire:model.blur="formImportRange.to_source_id"
                            />
                            @error('formImportRange.to_source_id')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </fieldset>

                <div class="tm-footer">
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-bind:disabled="importRangeSubmitting"
                        x-on:click="closeImportRangeModal()"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="tm-btn tm-btn--primary"
                        x-bind:disabled="importRangeSubmitting"
                    >
                        <x-loading.busy-button
                            alpine-busy="importRangeSubmitting"
                            idle-label="Queue import"
                            busy-label="Queuing…"
                        />
                    </button>
                </div>
            </form>
        </x-form-modal>
    </div>
</x-filament::page>
