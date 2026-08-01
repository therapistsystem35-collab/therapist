<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/settings.css')) }}" rel="stylesheet">
    @endpush

    @php
        $tabs = [
            'profile' => 'Profile',
            'security' => 'Security',
        ];
    @endphp

    <div
        class="tm-settings-page"
        x-data="{
            activeTab: 'profile',
            confirmModalOpen: false,
            settingsSaveSubmitting: false,
            pendingSaveAction: null,
            pendingSectionLabel: '',
            passwordConfirmModalOpen: false,
            passwordSaveSubmitting: false,
            revokeConfirmModalOpen: false,
            revokeSubmitting: false,
            pendingRevokeFingerprintId: null,
            pendingRevokeLabel: '',

            stripLbpRateInput(val) {
                return String(val || '').replace(/[^\d]/g, '');
            },
            formatLbpRateDisplay(val) {
                val = this.stripLbpRateInput(val);
                if (!val) return '';
                return val.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            },
            onLbpRateInput(ev) {
                var raw = this.stripLbpRateInput(ev.target.value);
                ev.target.value = this.formatLbpRateDisplay(raw);
                $wire.set('formLbpRate', ev.target.value);
            },
            onLbpRateBlur(ev) {
                var formatted = this.formatLbpRateDisplay(this.stripLbpRateInput(ev.target.value));
                ev.target.value = formatted;
                $wire.set('formLbpRate', formatted);
            },

            setTab(tab) {
                this.activeTab = tab;
            },
            requestSettingsSave(action, label, formEl = null) {
                if (formEl && ! formEl.reportValidity()) {
                    return;
                }
                if (action === 'saveCurrency' && formEl) {
                    var rateEl = formEl.querySelector('#settings-lbp-rate');
                    if (rateEl) {
                        var formatted = this.formatLbpRateDisplay(this.stripLbpRateInput(rateEl.value));
                        rateEl.value = formatted;
                        $wire.set('formLbpRate', formatted);
                    }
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
                $wire.saveSecurity()
                    .catch(() => {})
                    .finally(() => {
                        this.passwordSaveSubmitting = false;
                        this.passwordConfirmModalOpen = false;
                    });
            },
            requestDeviceRevoke(fingerprintId, label) {
                this.pendingRevokeFingerprintId = fingerprintId;
                this.pendingRevokeLabel = label;
                this.revokeConfirmModalOpen = true;
            },
            cancelDeviceRevoke() {
                if (this.revokeSubmitting) {
                    return;
                }
                this.revokeConfirmModalOpen = false;
                this.pendingRevokeFingerprintId = null;
                this.pendingRevokeLabel = '';
            },
            confirmDeviceRevoke() {
                if (this.revokeSubmitting || ! this.pendingRevokeFingerprintId) {
                    return;
                }
                this.revokeSubmitting = true;
                $wire.revokeDevice(this.pendingRevokeFingerprintId)
                    .catch(() => {})
                    .finally(() => {
                        this.revokeSubmitting = false;
                        this.revokeConfirmModalOpen = false;
                        this.pendingRevokeFingerprintId = null;
                        this.pendingRevokeLabel = '';
                    });
            },
        }"
        x-on:close-physio-password-confirm-modal.window="passwordConfirmModalOpen = false"
        x-on:close-physio-devices-revoke-confirm-modal.window="revokeConfirmModalOpen = false"
        x-effect="document.body.style.overflow = ( confirmModalOpen || passwordConfirmModalOpen || revokeConfirmModalOpen) ? 'hidden' : ''"
    >
        <header class="tm-settings-page__header">
            <div>
                <h1 class="tm-settings-page__title">Settings</h1>
                <p class="tm-settings-page__subtitle">
                    Manage your profile and account security.
                </p>
            </div>
        </header>

        <nav class="tm-settings-tabs" aria-label="Settings sections">
            @foreach ($tabs as $key => $label)
                <button
                    type="button"
                    class="tm-settings-tab"
                    x-bind:class="{ 'is-active': activeTab === @js($key) }"
                    x-on:click="setTab(@js($key))"
                >
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        <div x-show="activeTab === 'profile'" x-cloak>
            <div class="tm-settings-card">
                <header class="tm-settings-card__head">
                    <h2 class="tm-settings-card__title">Profile</h2>
                </header>
                <form
                    class="tm-settings-card__body"
                    x-on:submit.prevent="requestSettingsSave('saveProfile', 'Profile', $el)"
                >
                    <div class="tm-grid">
                        <div class="tm-field">
                            <label for="profile-first-name" class="tm-label">
                                First name <span class="tm-required">*</span>
                            </label>
                            <input
                                id="profile-first-name"
                                type="text"
                                class="tm-input @error('formProfile.first_name') is-invalid @enderror"
                                required
                                minlength="1"
                                maxlength="100"
                                autocomplete="given-name"
                                wire:model.blur="formProfile.first_name"
                            />
                            @error('formProfile.first_name')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="profile-middle-name" class="tm-label">Middle name</label>
                            <input
                                id="profile-middle-name"
                                type="text"
                                class="tm-input @error('formProfile.middle_name') is-invalid @enderror"
                                maxlength="100"
                                autocomplete="additional-name"
                                wire:model.blur="formProfile.middle_name"
                            />
                            @error('formProfile.middle_name')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="profile-last-name" class="tm-label">
                                Last name <span class="tm-required">*</span>
                            </label>
                            <input
                                id="profile-last-name"
                                type="text"
                                class="tm-input @error('formProfile.last_name') is-invalid @enderror"
                                required
                                minlength="1"
                                maxlength="100"
                                autocomplete="family-name"
                                wire:model.blur="formProfile.last_name"
                            />
                            @error('formProfile.last_name')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="profile-email" class="tm-label">
                                Email <span class="tm-required">*</span>
                            </label>
                            <input
                                id="profile-email"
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
                            <label for="profile-phone" class="tm-label">
                                Phone <span class="tm-required">*</span>
                            </label>
                            <x-phone-country-input id="profile-phone" model="formProfile.phone" :value="$formProfile['phone'] ?? ''" class="tm-input @error('formProfile.phone') is-invalid @enderror" blur />
                            @error('formProfile.phone')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="profile-gender" class="tm-label">
                                Gender <span class="tm-required">*</span>
                            </label>
                            <select
                                id="profile-gender"
                                class="tm-input @error('formProfile.gender') is-invalid @enderror"
                                required
                                wire:model.blur="formProfile.gender"
                            >
                                <option value="">Select gender</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </select>
                            @error('formProfile.gender')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="tm-settings-card__actions">
                        <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                            <span class="pcd-btn__label">Save changes</span>
                        </button>
                    </div>
                </form>
            </div>

            <div class="tm-settings-profile-pair">
                <article class="tm-settings-card tm-settings-card--compact">
                    <header class="tm-settings-card__head">
                        <h2 class="tm-settings-card__title">Currency</h2>
                    </header>
                    <form
                        class="tm-settings-card__body"
                        x-on:submit.prevent="requestSettingsSave('saveCurrency', 'Currency', $el)"
                    >
                        <div class="tm-field">
                            <label for="settings-currency" class="tm-label">
                                Display currency <span class="tm-required">*</span>
                            </label>
                            <select
                                id="settings-currency"
                                class="tm-input @error('formCurrency') is-invalid @enderror"
                                required
                                wire:model.blur="formCurrency"
                            >
                                <option value="USD">USD ($)</option>
                                <option value="LBP">LBP (L.L.)</option>
                            </select>
                            @error('formCurrency')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="settings-lbp-rate" class="tm-label">
                                LBP rate <span class="tm-label-hint">(1 USD = ? L.L)</span>
                                <span class="tm-required">*</span>
                            </label>
                            <input
                                id="settings-lbp-rate"
                                type="text"
                                inputmode="numeric"
                                class="tm-input @error('formLbpRate') is-invalid @enderror"
                                required
                                placeholder="e.g. 89,500"
                                x-init="$el.value = $wire.formLbpRate"
                                x-effect="$el.value = $wire.formLbpRate"
                                x-on:input="onLbpRateInput($event)"
                                x-on:blur="onLbpRateBlur($event)"
                            >
                            @error('formLbpRate')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-settings-card__actions">
                            <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                <span class="pcd-btn__label">Save currency</span>
                            </button>
                        </div>
                    </form>
                </article>

                @if(isset($storageStats))
                    <article class="tm-settings-card tm-settings-card--compact">
                        <header class="tm-settings-card__head">
                            <h2 class="tm-settings-card__title">Storage</h2>
                        </header>
                        <div class="tm-settings-card__body">
                            <div class="stg-usage-row">
                                <div class="stg-usage-row__main">
                                    <div class="stg-usage-row__labels">
                                        <span class="stg-usage-row__used">{{ $storageStats['used_label'] }}</span>
                                        <span class="stg-usage-row__percent">{{ $storageStats['used_percent'] }}%</span>
                                    </div>
                                    <div class="stg-bar-track">
                                        <div
                                            class="stg-bar-fill {{ $storageStats['status'] }}"
                                            style="width: {{ $storageStats['used_percent'] }}%;"
                                        ></div>
                                    </div>
                                </div>
                                <div class="stg-usage-row__badge">
                                    <span class="stg-badge {{ $storageStats['status'] }}">
                                        {{ strtoupper($storageStats['status']) }}
                                    </span>
                                </div>
                            </div>

                            <div class="stg-stats-row">
                                <div>
                                    <p class="stg-stat-label">Used</p>
                                    <p class="stg-stat-value">
                                        {{ $storageStats['used_bytes'] <= 0
                                            ? '0 B'
                                            : ($storageStats['quota_mb'] >= 1024
                                                ? round($storageStats['used_bytes'] / 1073741824, 1) . ' GB'
                                                : round($storageStats['used_bytes'] / 1048576, 1) . ' MB') }}
                                    </p>
                                </div>
                                <div>
                                    <p class="stg-stat-label">Files</p>
                                    <p class="stg-stat-value">
                                        {{ number_format($storageStats['file_count']) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="stg-stat-label">Remaining</p>
                                    <p class="stg-stat-value">{{ $storageStats['remaining_label'] }}</p>
                                </div>
                                <div>
                                    <p class="stg-stat-label">Quota</p>
                                    <p class="stg-stat-value">
                                        {{ $storageStats['quota_mb'] >= 1024
                                            ? round($storageStats['quota_mb'] / 1024, 1) . ' GB'
                                            : $storageStats['quota_mb'] . ' MB' }}
                                    </p>
                                </div>
                            </div>

                            @if($storageStats['status'] === 'warning')
                                <div class="stg-alert warning">
                                    You are approaching your storage limit.
                                    Contact your administrator to increase your quota.
                                </div>
                            @elseif($storageStats['status'] === 'full')
                                <div class="stg-alert full">
                                    Your storage is full. New file uploads are blocked.
                                    Contact your administrator to increase your quota.
                                </div>
                            @endif
                        </div>
                    </article>
                @endif

                <article class="tm-settings-card tm-settings-card--compact">
                    <header class="tm-settings-card__head">
                        <h2 class="tm-settings-card__title">Devices</h2>
                        @if(count($devices) > 0)
                            <p class="tm-settings-card__subtitle">
                                {{ count($devices) }} active {{ count($devices) === 1 ? 'device' : 'devices' }}
                            </p>
                        @endif
                    </header>
                    <div class="tm-settings-card__body">
                        @if(empty($devices))
                            <p class="dev-empty">No active devices.</p>
                        @else
                            <ul class="dev-device-list">
                                @foreach($devices as $device)
                                    <li class="dev-device-row">
                                        <div class="dev-device-row__main">
                                            <div class="dev-device-row__label">
                                                {{ $device->label() }}
                                                @if($device->isCurrent)
                                                    <span class="dev-badge dev-badge--current">This device</span>
                                                @endif
                                            </div>
                                        </div>
                                        @if($device->isRevocable)
                                            <div class="dev-device-row__action">
                                                <button
                                                    type="button"
                                                    class="pcd-btn pcd-btn--danger-outline pcd-btn--section-edit"
                                                    x-on:click="requestDeviceRevoke({{ $device->id }}, @js($device->label()))"
                                                >
                                                    <span class="pcd-btn__label">Log out</span>
                                                </button>
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </article>
            </div>
        </div>

        <div class="tm-settings-card" x-show="activeTab === 'security'" x-cloak>
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Security</h2>
            </header>
            <form
                class="tm-settings-card__body"
                x-data="{
                    showCurrentPassword: false,
                    showNewPassword: false,
                    showConfirmPassword: false,
                    securityNewPassword: '',
                    securityConfirmPassword: '',
                    passwordsHaveContent() {
                        return String(this.securityNewPassword || '').length > 0
                            && String(this.securityConfirmPassword || '').length > 0;
                    },
                    passwordsMatch() {
                        return String(this.securityNewPassword || '') === String(this.securityConfirmPassword || '');
                    },
                }"
                x-on:close-physio-password-confirm-modal.window="securityNewPassword = ''; securityConfirmPassword = ''"
                x-on:submit.prevent="requestPasswordChange($el)"
            >
                <div class="stg-password-stack">
                    <div class="tm-field">
                        <label for="current-password" class="tm-label">
                            Current password <span class="tm-required">*</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="current-password"
                                x-bind:type="showCurrentPassword ? 'text' : 'password'"
                                class="tm-input tm-input--password @error('formSecurity.current_password') is-invalid @enderror"
                                required
                                autocomplete="current-password"
                                wire:model.blur="formSecurity.current_password"
                            />
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="showCurrentPassword = !showCurrentPassword"
                                x-bind:aria-label="showCurrentPassword ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="showCurrentPassword.toString()"
                                tabindex="-1"
                            >
                                <svg x-show="!showCurrentPassword" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="showCurrentPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        @error('formSecurity.current_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="new-password" class="tm-label">
                            New password <span class="tm-required">*</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="new-password"
                                x-bind:type="showNewPassword ? 'text' : 'password'"
                                class="tm-input tm-input--password @error('formSecurity.new_password') is-invalid @enderror"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                x-model="securityNewPassword"
                                wire:model.blur="formSecurity.new_password"
                            />
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="showNewPassword = !showNewPassword"
                                x-bind:aria-label="showNewPassword ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="showNewPassword.toString()"
                                tabindex="-1"
                            >
                                <svg x-show="!showNewPassword" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="showNewPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        <span class="tm-hint stg-password-hint">At least 8 characters</span>
                        @error('formSecurity.new_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="confirm-password" class="tm-label">
                            Confirm password <span class="tm-required">*</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="confirm-password"
                                x-bind:type="showConfirmPassword ? 'text' : 'password'"
                                class="tm-input tm-input--password @error('formSecurity.confirm_password') is-invalid @enderror"
                                required
                                autocomplete="new-password"
                                x-model="securityConfirmPassword"
                                wire:model.blur="formSecurity.confirm_password"
                            />
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="showConfirmPassword = !showConfirmPassword"
                                x-bind:aria-label="showConfirmPassword ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="showConfirmPassword.toString()"
                                tabindex="-1"
                            >
                                <svg x-show="!showConfirmPassword" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="showConfirmPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        <span
                            x-show="passwordsHaveContent()"
                            x-cloak
                            class="stg-password-match"
                            x-bind:class="{ 'is-match': passwordsMatch(), 'is-mismatch': ! passwordsMatch() }"
                            x-text="passwordsMatch() ? 'Passwords match' : 'Passwords do not match'"
                            aria-live="polite"
                        ></span>
                        @error('formSecurity.confirm_password')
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
        </div>

        <x-settings-save-confirm-modal dialog-id="physio-settings-save-confirm" />

        <x-settings-password-confirm-modal
            dialog-id="physio-settings-password-confirm"
            body="Your new password will replace the current one for this therapist account."
        />

        <x-devices-revoke-confirm-modal dialog-id="physio-devices-revoke-confirm" />
    </div>
</x-filament::page>
