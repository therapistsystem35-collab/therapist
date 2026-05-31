<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/settings.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/plan-modal.css') }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="{
            confirmOpen: false,
            saving: false,
            pendingAction: null,
            pendingLabel: '',

            // ───── Limits (kept in sync with server rules via getViewData) ─────
            sysNameMax: @js($systemNameMaxLength),
            emailSigMax: @js($emailSignatureMaxLength),
            sessTimeoutMin: @js($sessionTimeoutMinMinutes),
            sessTimeoutMax: @js($sessionTimeoutMaxMinutes),
            allowedExts: @js($uploadExtensionsOrdered),

            // ───── Per-field client validation (instant, no debounce) ─────
            sysNameError() {
                const v = String($wire.formGeneral?.system_name ?? '').trim();
                if (v.length === 0)               return 'System name is required.';
                if (v.length > this.sysNameMax)   return 'System name must be ' + this.sysNameMax + ' characters or fewer.';
                return '';
            },
            sessionTimeoutError() {
                const raw = $wire.formGeneral?.session_timeout;
                if (raw === '' || raw === null || raw === undefined) return 'Session timeout is required.';
                const n = Number(raw);
                if (!Number.isFinite(n) || !Number.isInteger(n))     return 'Session timeout must be an integer.';
                if (n < this.sessTimeoutMin || n > this.sessTimeoutMax) {
                    return 'Must be between ' + this.sessTimeoutMin + ' and ' + this.sessTimeoutMax + ' minutes.';
                }
                return '';
            },
            primaryColorError() {
                const v = String($wire.formBranding?.primary_color ?? '').trim();
                if (v.length === 0) return 'Primary color is required.';
                if (!/^#[0-9a-fA-F]{6}$/.test(v)) return 'Use # followed by exactly 6 hex digits (e.g. #3e6ab3).';
                return '';
            },
            emailSigError() {
                const v = String($wire.formBranding?.email_signature ?? '');
                if (v.trim().length === 0)        return 'Email signature is required.';
                if (v.length > this.emailSigMax)  return 'Email signature must be ' + this.emailSigMax + ' characters or fewer.';
                return '';
            },
            allowedTypesError() {
                const arr = $wire.formUpload?.allowed_file_types;
                if (!Array.isArray(arr) || arr.length === 0) return 'Select at least one allowed file type.';
                const bad = arr.find(x => !this.allowedExts.includes(String(x).toLowerCase()));
                if (bad) return 'Unsupported extension: ' + bad;
                return '';
            },

            // ───── Per-section validity (drives Save button :disabled) ─────
            get generalValid()       { return this.sysNameError() === '' && this.sessionTimeoutError() === ''; },
            get brandingValid()      { return this.primaryColorError() === '' && this.emailSigError() === ''; },
            get uploadValid()        { return this.allowedTypesError() === ''; },
            get notificationsValid() { return true; },
            isSectionValid(action) {
                return ({
                    saveGeneral:       this.generalValid,
                    saveBranding:      this.brandingValid,
                    saveUpload:        this.uploadValid,
                    saveNotifications: this.notificationsValid,
                })[action] ?? true;
            },

            request(action, label) {
                if (!this.isSectionValid(action)) return;
                this.pendingAction = action;
                this.pendingLabel = label;
                this.confirmOpen = true;
            },
            cancel() {
                if (this.saving) return;
                this.confirmOpen = false;
                this.pendingAction = null;
                this.pendingLabel = '';
            },
            confirm() {
                if (this.saving || !this.pendingAction) return;
                if (!this.isSectionValid(this.pendingAction)) {
                    this.cancel();
                    return;
                }
                this.saving = true;
                $wire[this.pendingAction]()
                    .catch(() => {})
                    .finally(() => {
                        this.saving = false;
                        this.confirmOpen = false;
                        this.pendingAction = null;
                        this.pendingLabel = '';
                    });
            },
        }"
        @keydown.escape.window="cancel()"
    >
        <div class="admin-page-shell__card settings-page">
            <header class="settings-page__header">
                <div>
                    <h1 class="settings-page__title">Settings</h1>
                    <p class="settings-page__subtitle">
                        System-level configuration for general preferences, branding, uploads, and notifications.
                    </p>
                </div>
            </header>

            <section class="settings-page__grid" aria-label="Settings sections">
                <div class="settings-page__column">
                {{-- ─────────────────────── General Settings ─────────────────────── --}}
                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">General Settings</h2>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label" for="system-name">System name</label>
                                <input
                                    id="system-name"
                                    class="settings-page__input"
                                    :class="{ 'settings-page__input--invalid': sysNameError() }"
                                    type="text"
                                    maxlength="{{ $systemNameMaxLength }}"
                                    autocomplete="organization"
                                    wire:model.live.debounce.400ms="formGeneral.system_name"
                                    :aria-invalid="sysNameError() ? 'true' : 'false'"
                                />
                                <p class="settings-page__hint">Required · max {{ $systemNameMaxLength }} characters</p>
                                @error('formGeneral.system_name')
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="time-zone">Time zone</label>
                                <select id="time-zone" class="settings-page__select" required wire:model.live="formGeneral.time_zone">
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
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="session-timeout">Session timeout (minutes)</label>
                                <input
                                    id="session-timeout"
                                    class="settings-page__input"
                                    :class="{ 'settings-page__input--invalid': sessionTimeoutError() }"
                                    type="number"
                                    inputmode="numeric"
                                    min="{{ $sessionTimeoutMinMinutes }}"
                                    max="{{ $sessionTimeoutMaxMinutes }}"
                                    step="1"
                                    wire:model.live.debounce.400ms="formGeneral.session_timeout"
                                    :aria-invalid="sessionTimeoutError() ? 'true' : 'false'"
                                />
                                <p class="settings-page__hint">
                                    Between {{ $sessionTimeoutMinMinutes }} and {{ $sessionTimeoutMaxMinutes }} minutes
                                </p>
                                @error('formGeneral.session_timeout')
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label">Maintenance mode</label>
                                <label class="settings-page__toggle" for="maintenance-mode">
                                    <input id="maintenance-mode" type="checkbox" wire:model="formGeneral.maintenance_mode" />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Enable</span>
                                </label>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button
                                type="button"
                                class="settings-page__save-btn"
                                :disabled="!generalValid"
                                :aria-disabled="!generalValid ? 'true' : 'false'"
                                :title="!generalValid ? 'Fix the highlighted fields first.' : null"
                                @click="request('saveGeneral', 'General Settings')"
                            >
                                Save
                            </button>
                        </div>
                    </div>
                </article>

                {{-- ─────────────────────── File Upload Limits ─────────────────────── --}}
                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">File Upload Limits</h2>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label" for="max-upload-size">Max upload size</label>
                                <select id="max-upload-size" class="settings-page__select" required wire:model.live="formUpload.max_upload_size">
                                    <option value="10">10 MB</option>
                                    <option value="20">20 MB</option>
                                    <option value="50">50 MB</option>
                                    <option value="100">100 MB</option>
                                    <option value="250">250 MB</option>
                                    <option value="500">500 MB</option>
                                </select>
                                @error('formUpload.max_upload_size')
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="settings-page__field settings-page__field--full">
                                <span class="settings-page__label">Allowed file types</span>
                                <p class="settings-page__hint settings-page__hint--tight">
                                    Choose one or more extensions. At least one must stay selected.
                                </p>
                                <div
                                    class="settings-page__type-grid"
                                    :class="{ 'settings-page__type-grid--invalid': allowedTypesError() }"
                                    role="group"
                                    aria-label="Allowed upload file types"
                                    :aria-invalid="allowedTypesError() ? 'true' : 'false'"
                                >
                                    @foreach ($uploadExtensionsOrdered as $ext)
                                        <label class="settings-page__type-toggle" for="upload-type-{{ $ext }}">
                                            <input
                                                id="upload-type-{{ $ext }}"
                                                type="checkbox"
                                                value="{{ $ext }}"
                                                wire:model.live="formUpload.allowed_file_types"
                                            />
                                            <span class="settings-page__type-toggle-track" aria-hidden="true"></span>
                                            <span class="settings-page__type-toggle-text">{{ $uploadExtensionLabels[$ext] ?? strtoupper($ext) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('formUpload.allowed_file_types')
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button
                                type="button"
                                class="settings-page__save-btn"
                                :disabled="!uploadValid"
                                :aria-disabled="!uploadValid ? 'true' : 'false'"
                                :title="!uploadValid ? 'Fix the highlighted fields first.' : null"
                                @click="request('saveUpload', 'File Upload Limits')"
                            >
                                Save
                            </button>
                        </div>
                    </div>
                </article>
                </div>

                <div class="settings-page__column">
                {{-- ─────────────────────── Branding ─────────────────────── --}}
                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">Branding</h2>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label">Logo placeholder</label>
                                <div class="settings-page__logo-placeholder" aria-label="Logo placeholder">
                                    <span class="settings-page__logo-placeholder-text">Upload logo (coming soon)</span>
                                </div>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="brand-primary">Primary color</label>
                                <input
                                    id="brand-primary"
                                    class="settings-page__input"
                                    :class="{ 'settings-page__input--invalid': primaryColorError() }"
                                    type="text"
                                    placeholder="#3e6ab3"
                                    maxlength="7"
                                    autocomplete="off"
                                    wire:model.live.debounce.400ms="formBranding.primary_color"
                                    :aria-invalid="primaryColorError() ? 'true' : 'false'"
                                />
                                <p class="settings-page__hint">Format #RRGGBB (hashtag + 6 hex digits)</p>
                                @error('formBranding.primary_color')
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label" for="signature-email">Email signature</label>
                                <textarea
                                    id="signature-email"
                                    class="settings-page__textarea"
                                    :class="{ 'settings-page__textarea--invalid': emailSigError() }"
                                    rows="3"
                                    maxlength="{{ $emailSignatureMaxLength }}"
                                    wire:model.live.debounce.400ms="formBranding.email_signature"
                                    :aria-invalid="emailSigError() ? 'true' : 'false'"
                                ></textarea>
                                <p class="settings-page__hint">Required · max {{ $emailSignatureMaxLength }} characters</p>
                                @error('formBranding.email_signature')
                                    <p class="settings-page__error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button
                                type="button"
                                class="settings-page__save-btn"
                                :disabled="!brandingValid"
                                :aria-disabled="!brandingValid ? 'true' : 'false'"
                                :title="!brandingValid ? 'Fix the highlighted fields first.' : null"
                                @click="request('saveBranding', 'Branding')"
                            >
                                Save
                            </button>
                        </div>
                    </div>
                </article>

                {{-- ─────────────────────── Notifications ─────────────────────── --}}
                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">Notifications</h2>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label">Payment reminders</label>
                                <label class="settings-page__toggle" for="notif-payment">
                                    <input
                                        id="notif-payment"
                                        type="checkbox"
                                        wire:model="formNotifications.payment_reminder"
                                    />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">On</span>
                                </label>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label">Expiry reminders</label>
                                <label class="settings-page__toggle" for="notif-expiry">
                                    <input
                                        id="notif-expiry"
                                        type="checkbox"
                                        wire:model="formNotifications.expiry_reminders"
                                    />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">On</span>
                                </label>
                            </div>

                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label">Verification updates</label>
                                <label class="settings-page__toggle" for="notif-verification">
                                    <input id="notif-verification" type="checkbox" disabled />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Coming soon</span>
                                </label>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button
                                type="button"
                                class="settings-page__save-btn"
                                :disabled="!notificationsValid"
                                :aria-disabled="!notificationsValid ? 'true' : 'false'"
                                @click="request('saveNotifications', 'Notifications')"
                            >
                                Save
                            </button>
                        </div>
                    </div>
                </article>
                </div>
            </section>
        </div>

        {{-- ─────────────────────── Confirmation Modal (Alpine, instant) ─────────────────────── --}}
        <div
            class="plan-modal__overlay"
            :class="{
                'plan-modal__overlay--visible': confirmOpen,
                'plan-modal__overlay--busy': confirmOpen && saving,
            }"
            role="presentation"
            @click.self="cancel()"
        >
            <div
                class="plan-modal__dialog plan-modal__dialog--narrow"
                role="dialog"
                aria-modal="true"
                aria-labelledby="settings-confirm-title"
                :aria-busy="saving ? 'true' : 'false'"
                @click.stop
            >
                <div class="plan-modal__header">
                    <div>
                        <h2 id="settings-confirm-title" class="plan-modal__title">Save changes?</h2>
                        <p class="plan-modal__subtitle">
                            Apply changes to
                            <strong class="plan-modal__subtitle-strong" x-text="pendingLabel"></strong>?
                        </p>
                    </div>
                    <button
                        type="button"
                        class="plan-modal__close"
                        aria-label="Close"
                        :disabled="saving"
                        @click.stop.prevent="cancel()"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M18 6 6 18M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="plan-modal__section plan-modal__section--flush-bottom">
                    <p class="settings-page__confirm-hint">
                        These values will be persisted to the admin settings record.
                        You can change them again at any time.
                    </p>
                </div>

                <div class="plan-modal__footer">
                    <button
                        type="button"
                        class="plan-modal__btn plan-modal__btn--ghost"
                        :disabled="saving"
                        @click.stop.prevent="cancel()"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="plan-modal__btn plan-modal__btn--primary"
                        :disabled="saving"
                        @click.stop.prevent="confirm()"
                    >
                        <span x-show="!saving">Confirm save</span>
                        <span x-show="saving">Saving…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-filament::page>
