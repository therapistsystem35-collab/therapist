<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')

    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/settings.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/settings.css')) }}" rel="stylesheet">
    @endpush

    @php
        $tabs = [
            'profile' => 'Profile',
            'appointment' => 'Appointment',
            'security' => 'Security',
        ];
        $locationRowsById = $locationRowsById ?? [];
        $appointmentRemindersEnabled = (bool) ($appointmentRemindersEnabled ?? false);
        $upcomingScheduledAppointmentCount = (int) ($upcomingScheduledAppointmentCount ?? 0);
    @endphp

    <script
        type="application/json"
        id="physio-location-rows-payload"
        wire:key="physio-location-rows-{{ collect($locationRowsById)->keys()->join('-') }}-{{ count($locationRowsById) }}"
    >@json($locationRowsById)</script>

    <div
        class="tm-settings-page"
        x-data="{
            activeTab: @js($activeTab),
            confirmModalOpen: false,
            settingsSaveSubmitting: false,
            pendingSaveAction: null,
            upcomingScheduledCount: {{ $upcomingScheduledAppointmentCount }},
            pendingSectionLabel: '',
            reminderModeConfirmOpen: false,
            reminderModeConfirmSubmitting: false,
            pendingReminderMode: null,
            passwordConfirmModalOpen: false,
            passwordSaveSubmitting: false,
            revokeConfirmModalOpen: false,
            revokeSubmitting: false,
            pendingRevokeFingerprintId: null,
            pendingRevokeLabel: '',
            locationFormModalOpen: false,
            locationFormSubmitting: false,
            editingLocationIdLocal: null,
            locationDraft: { name: '', address: '', phone: '', maps_url: '', is_default: false },
            locationRowsById: @js($locationRowsById),
            locationsCount: @js($locations->count()),
            locationFormExampleAddress: @js($locationFormExampleAddress),
            locationFormExamplePhone: @js($locationFormExamplePhone),
            syncLocationRowsById() {
                const el = document.getElementById('physio-location-rows-payload');
                if (! el || ! el.textContent) {
                    return;
                }
                try {
                    this.locationRowsById = JSON.parse(el.textContent);
                    this.locationsCount = Object.keys(this.locationRowsById).length;
                } catch (error) {
                    // keep existing map
                }
            },
            locationDeleteConfirmOpen: false,
            locationDeleteSubmitting: false,
            pendingDeleteLocationId: null,
            pendingDeleteLocationName: '',

            defaultLocationDraft() {
                return {
                    name: '',
                    address: '',
                    phone: '',
                    maps_url: '',
                    is_default: this.locationsCount === 0,
                };
            },
            mapRowToLocationDraft(row) {
                return {
                    name: row.name || '',
                    address: row.address || '',
                    phone: row.phone || '',
                    maps_url: row.maps_url || '',
                    is_default: !! row.is_default,
                };
            },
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
            openCreateLocation() {
                this.editingLocationIdLocal = null;
                this.locationDraft = {
                    ...this.defaultLocationDraft(),
                    address: this.locationFormExampleAddress,
                    phone: this.locationFormExamplePhone,
                };
                this.locationFormModalOpen = true;
            },
            openEditLocationById(locationId) {
                const row = this.locationRowsById[String(locationId)] || this.locationRowsById[locationId];
                if (! row) {
                    return;
                }
                this.editingLocationIdLocal = Number(row.id);
                this.locationDraft = this.mapRowToLocationDraft(row);
                $wire.set('previewLocationId', Number(row.id));
                this.locationFormModalOpen = true;
            },
            closeLocationForm() {
                if (this.locationFormSubmitting) {
                    return;
                }
                this.locationFormModalOpen = false;
                this.editingLocationIdLocal = null;
                this.locationDraft = this.defaultLocationDraft();
                $wire.resetLocationForm();
            },
            closeLocationFormFromServer() {
                this.locationFormModalOpen = false;
                this.editingLocationIdLocal = null;
                this.locationDraft = this.defaultLocationDraft();
            },
            submitLocationForm(formEl) {
                if (this.locationFormSubmitting || (formEl && ! formEl.reportValidity())) {
                    return;
                }
                this.locationFormSubmitting = true;
                $wire.saveLocationFromClient(this.editingLocationIdLocal, this.locationDraft)
                    .catch(() => {})
                    .finally(() => {
                        this.locationFormSubmitting = false;
                    });
            },
            requestLocationDelete(locationId, locationName) {
                this.pendingDeleteLocationId = locationId;
                this.pendingDeleteLocationName = locationName;
                this.locationDeleteConfirmOpen = true;
            },
            cancelLocationDelete() {
                if (this.locationDeleteSubmitting) {
                    return;
                }
                this.locationDeleteConfirmOpen = false;
                this.pendingDeleteLocationId = null;
                this.pendingDeleteLocationName = '';
            },
            confirmLocationDelete() {
                if (this.locationDeleteSubmitting || ! this.pendingDeleteLocationId) {
                    return;
                }
                this.locationDeleteSubmitting = true;
                $wire.deleteLocation(this.pendingDeleteLocationId)
                    .catch(() => {})
                    .finally(() => {
                        this.locationDeleteSubmitting = false;
                    });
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
            requestReminderModeChange(mode) {
                if ($wire.formReminderMode === mode) {
                    return;
                }
                this.pendingReminderMode = mode;
                this.reminderModeConfirmOpen = true;
            },
            cancelReminderModeChange() {
                if (this.reminderModeConfirmSubmitting) {
                    return;
                }
                this.reminderModeConfirmOpen = false;
                this.pendingReminderMode = null;
            },
            confirmReminderModeChange() {
                if (this.reminderModeConfirmSubmitting || ! this.pendingReminderMode) {
                    return;
                }
                this.reminderModeConfirmSubmitting = true;
                $wire.selectReminderMode(this.pendingReminderMode)
                    .catch(() => {})
                    .finally(() => {
                        this.reminderModeConfirmSubmitting = false;
                        this.reminderModeConfirmOpen = false;
                        this.pendingReminderMode = null;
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
        x-init="
            syncLocationRowsById();
            const onLocationRowsUpdated = () => syncLocationRowsById();
            document.addEventListener('livewire:morph.updated', onLocationRowsUpdated);
            document.addEventListener('livewire:navigated', onLocationRowsUpdated);
        "
        x-on:close-physio-password-confirm-modal.window="passwordConfirmModalOpen = false"
        x-on:close-physio-devices-revoke-confirm-modal.window="revokeConfirmModalOpen = false"
        x-on:close-physio-location-form-modal.window="closeLocationFormFromServer()"
        x-on:close-physio-location-delete-confirm-modal.window="locationDeleteConfirmOpen = false; pendingDeleteLocationId = null; pendingDeleteLocationName = ''"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('settings', (confirmModalOpen || reminderModeConfirmOpen || passwordConfirmModalOpen || revokeConfirmModalOpen || locationFormModalOpen || locationDeleteConfirmOpen))"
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
                    x-bind:aria-current="activeTab === @js($key) ? 'page' : null"
                    x-on:click="setTab(@js($key))"
                >
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        <div class="tm-settings-panel" x-show="activeTab === 'profile'" x-cloak>
            <div class="tm-settings-workspace tm-settings-workspace--profile">
                <section class="tm-settings-sheet" aria-labelledby="settings-profile-heading">
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-profile-heading" class="tm-settings-sheet__title">Profile</h2>
                        <p class="tm-settings-sheet__lede">Name and contact details used on patient records and reminders.</p>
                    </header>
                        <form
                            class="tm-settings-sheet__body"
                            x-on:submit.prevent="requestSettingsSave('saveProfile', 'Profile', $el)"
                        >
                            <div class="tm-settings-form-section">
                                <p class="tm-settings-form-section__label">Personal details</p>
                                <div class="tm-grid tm-grid--profile-names">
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
                                            x-name-capitalize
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
                                            x-name-capitalize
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
                                            x-name-capitalize
                                        />
                                        @error('formProfile.last_name')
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
                            </div>

                            <div class="tm-settings-form-section">
                                <p class="tm-settings-form-section__label">Contact information</p>
                                <div class="tm-grid tm-grid--profile-contact">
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
                                </div>
                            </div>

                            <div class="tm-settings-sheet__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save changes</span>
                                </button>
                            </div>
                        </form>
                </section>

                <section class="tm-settings-sheet" aria-labelledby="settings-practice-heading">
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-practice-heading" class="tm-settings-sheet__title">Practice</h2>
                        <p class="tm-settings-sheet__lede">Billing conversion and appointment times.</p>
                    </header>
                    <div class="tm-settings-sheet__split">
                    <form
                            class="tm-settings-sheet__pane"
                            x-on:submit.prevent="requestSettingsSave('saveCurrency', 'Currency', $el)"
                        >
                            <div class="tm-settings-sheet__pane-head">
                                <h3 class="tm-settings-sheet__pane-title">Currency</h3>
                                <p class="tm-settings-sheet__pane-lede">Used when converting USD amounts to Lebanese pounds.</p>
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

                            <div class="tm-settings-sheet__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save rate</span>
                                </button>
                            </div>
                        </form>

                    <form
                            class="tm-settings-sheet__pane"
                            x-on:submit.prevent="requestSettingsSave('saveTimezone', 'Practice time zone', $el)"
                        >
                            <div class="tm-settings-sheet__pane-head">
                                <h3 class="tm-settings-sheet__pane-title">Practice time zone</h3>
                                <p class="tm-settings-sheet__pane-lede">Used for new appointments and reminders.</p>
                            </div>
                            <div class="tm-field">
                                <label for="settings-timezone" class="tm-label">
                                    Time zone <span class="tm-required">*</span>
                                </label>
                                <x-practice-timezone-input
                                    id="settings-timezone"
                                    model="formTimezone"
                                    :value="$formTimezone"
                                    button-class="tm-input @error('formTimezone') is-invalid @enderror"
                                />
                                @error('formTimezone')
                                    <span class="tm-error">{{ $message }}</span>
                                @enderror
                                <p class="tm-hint">This is the time zone your appointments and reminders are scheduled in. It should match where your patients are, not where you currently are. Changing this only affects appointments you book after this change — nothing already scheduled will move.</p>
                            </div>

                            <div class="tm-settings-sheet__actions">
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save time zone</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="tm-settings-sheet" aria-labelledby="settings-account-heading">
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-account-heading" class="tm-settings-sheet__title">Account</h2>
                        <p class="tm-settings-sheet__lede">Storage and signed-in browsers.</p>
                    </header>
                    <div class="tm-settings-sheet__split">
                    @if(isset($storageStats))
                        <article class="tm-settings-sheet__pane">
                            <div class="tm-settings-sheet__pane-head">
                                <h3 class="tm-settings-sheet__pane-title">Storage</h3>
                                <p class="tm-settings-sheet__pane-lede">Patient files and documents uploaded to your account.</p>
                            </div>
                                <div class="stg-usage-row">
                                    <div class="stg-usage-row__main">
                                        <div class="stg-usage-row__labels">
                                            <span class="stg-usage-row__used">{{ $storageStats['used_label'] }} / {{ $storageStats['quota_mb'] >= 1024 ? round($storageStats['quota_mb'] / 1024, 1) . ' GB' : $storageStats['quota_mb'] . ' MB' }}</span>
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

                                <div class="stg-stats-row stg-stats-row--compact">
                                    <div class="stg-stat-tile">
                                        <p class="stg-stat-label">Used</p>
                                        <p class="stg-stat-value">
                                            {{ $storageStats['used_bytes'] <= 0
                                                ? '0 B'
                                                : ($storageStats['quota_mb'] >= 1024
                                                    ? round($storageStats['used_bytes'] / 1073741824, 1) . ' GB'
                                                    : round($storageStats['used_bytes'] / 1048576, 1) . ' MB') }}
                                        </p>
                                    </div>
                                    <div class="stg-stat-tile">
                                        <p class="stg-stat-label">Files</p>
                                        <p class="stg-stat-value">{{ number_format($storageStats['file_count']) }}</p>
                                    </div>
                                    <div class="stg-stat-tile">
                                        <p class="stg-stat-label">Remaining</p>
                                        <p class="stg-stat-value">{{ $storageStats['remaining_label'] }}</p>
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
                        </article>
                    @endif

                    <article class="tm-settings-sheet__pane">
                        <div class="tm-settings-sheet__pane-head">
                            <h3 class="tm-settings-sheet__pane-title">Devices</h3>
                            <p class="tm-settings-sheet__pane-lede">
                                @if(count($devices) > 0)
                                    {{ count($devices) }} active {{ count($devices) === 1 ? 'device' : 'devices' }} — sign out devices you no longer use.
                                @else
                                    Browsers and devices currently signed in to your account.
                                @endif
                            </p>
                        </div>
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
                    </article>
                    </div>
                </section>
            </div>
        </div>

        <div class="tm-settings-panel tm-settings-appointment" x-show="activeTab === 'appointment'" x-cloak>
            <div class="tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout @unless($appointmentRemindersEnabled) appt-settings-layout--locations-only @endunless">
            <div class="appt-settings-stack">
            @if($appointmentRemindersEnabled)
                <section class="tm-settings-card appt-reminder-card tm-settings-card--compact" aria-labelledby="reminder-settings-heading">
                    <header class="tm-settings-card__head">
                        <h2 id="reminder-settings-heading" class="tm-settings-card__title">WhatsApp reminders</h2>
                    </header>

                    <div class="tm-settings-card__body appt-reminder-fields">
                        <div class="appt-reminder-field">
                            <span id="reminder-timing-heading">When to send</span>
                            <div class="appt-template-toggle appt-timing-block__toggle" role="radiogroup" aria-labelledby="reminder-timing-heading">
                                <button
                                    type="button"
                                    role="radio"
                                    class="appt-template-toggle__btn"
                                    data-reminder-mode="relative"
                                    x-on:click="requestReminderModeChange('relative')"
                                    x-bind:aria-checked="$wire.formReminderMode === 'relative' ? 'true' : 'false'"
                                    x-bind:class="{ 'is-selected': $wire.formReminderMode === 'relative' }"
                                    aria-checked="{{ $formReminderMode === 'relative' ? 'true' : 'false' }}"
                                    @class(['is-selected' => $formReminderMode === 'relative'])
                                >
                                    24 hours before
                                </button>
                                <button
                                    type="button"
                                    role="radio"
                                    class="appt-template-toggle__btn"
                                    data-reminder-mode="fixed_time"
                                    x-on:click="requestReminderModeChange('fixed_time')"
                                    x-bind:aria-checked="$wire.formReminderMode === 'fixed_time' ? 'true' : 'false'"
                                    x-bind:class="{ 'is-selected': $wire.formReminderMode === 'fixed_time' }"
                                    aria-checked="{{ $formReminderMode === 'fixed_time' ? 'true' : 'false' }}"
                                    @class(['is-selected' => $formReminderMode === 'fixed_time'])
                                >
                                    Fixed daily time
                                </button>
                            </div>
                            @if($formReminderMode === 'fixed_time')
                                <label class="appt-timing-block__time" for="reminder-time">
                                    <span>Daily send time</span>
                                    <input
                                        id="reminder-time"
                                        type="time"
                                        class="tm-input"
                                        wire:model="formReminderTime"
                                        required
                                    />
                                </label>
                            @endif
                            @error('formReminderMode')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
                            @error('formReminderTime')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
                        </div>

                        <div class="appt-reminder-field">
                            <label for="reminder-display-name" class="tm-label">
                                Name on the message
                                <span class="tm-hint">Saved to your profile; shown as therapist name in appointment reminders</span>
                            </label>
                            <input
                                id="reminder-display-name"
                                type="text"
                                class="tm-input"
                                wire:model.live="formReminderDisplayName"
                                maxlength="255"
                                autocomplete="name"
                                placeholder="{{ $this->reminderTherapistNameForUi() }}"
                            />
                            @error('formReminderDisplayName')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
                        </div>

                        <div class="appt-reminder-actions">
                            <button
                                id="save-reminder-settings"
                                type="button"
                                class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                                x-on:click="requestSettingsSave('saveReminderSettings', 'WhatsApp reminders')"
                            >
                                <span class="pcd-btn__label">Save</span>
                            </button>
                        </div>
                    </div>
                </section>
            @endif

            <div class="tm-settings-card appt-settings-card tm-settings-card--compact">
                <header class="tm-settings-card__head appt-settings-head">
                    <div>
                        <h2 class="tm-settings-card__title">Clinic locations</h2>
                    </div>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-on:click="openCreateLocation()"
                    >
                        <span class="pcd-btn__label">Add location</span>
                    </button>
                </header>

                <div class="tm-settings-card__body">
                    @if($locations->isEmpty())
                        <div class="appt-location-empty">
                            <div>
                                <h3>No clinic locations yet</h3>
                            </div>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary-blue pcd-btn--section-edit"
                                x-on:click="openCreateLocation()"
                            >
                                <span class="pcd-btn__label">Add location</span>
                            </button>
                        </div>
                    @else
                        <ul class="appt-location-list">
                            @foreach($locations as $location)
                                <li class="appt-location-row">
                                    <div class="appt-location-row__main">
                                        <div class="appt-location-row__titleline">
                                            <h3>{{ $location->name }}</h3>
                                            @if($location->is_default)
                                                <span class="appt-location-badge">Default</span>
                                            @endif
                                        </div>
                                        <dl class="appt-location-meta">
                                            @if($appointmentRemindersEnabled)
                                                <div>
                                                    <dt>Location name</dt>
                                                    <dd>{{ $location->name }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Address in reminder</dt>
                                                    <dd>{{ $this->reminderLocationLineForUi($location) }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Phone in reminder</dt>
                                                    <dd>{{ $this->reminderPhoneLineForUi($location) }}</dd>
                                                </div>
                                            @else
                                                <div>
                                                    <dt>Address</dt>
                                                    <dd>{{ $location->address ?: 'No address set' }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Phone</dt>
                                                    <dd>{{ $location->phone ? app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($location->phone) : 'No phone set' }}</dd>
                                                </div>
                                            @endif
                                            @if(filled($location->maps_url))
                                                <div>
                                                    <dt>Maps</dt>
                                                    <dd>
                                                        <a
                                                            href="{{ $location->maps_url }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >Google Maps</a>
                                                    </dd>
                                                </div>
                                            @endif
                                        </dl>
                                    </div>
                                    <div class="appt-location-row__actions">
                                        @unless($location->is_default)
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--secondary-blue pcd-btn--section-edit"
                                                wire:click="setDefaultLocation({{ $location->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="setDefaultLocation({{ $location->id }})"
                                            >
                                                <span class="pcd-btn__label">Set default</span>
                                            </button>
                                        @endunless
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                            x-on:click="openEditLocationById({{ (int) $location->id }})"
                                        >
                                            <span class="pcd-btn__label">Edit</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--danger-outline pcd-btn--section-edit"
                                            x-on:click="requestLocationDelete({{ $location->id }}, @js($location->name))"
                                        >
                                            <span class="pcd-btn__label">Delete</span>
                                        </button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
            </div>

            @if($appointmentRemindersEnabled)
                <aside
                    wire:key="appt-preview-{{ $previewLocationId }}-{{ md5($previewReminderLocationLine.$previewReminderPhoneLine.$previewReminderTherapistName) }}"
                    class="tm-settings-card appt-preview-card tm-settings-card--compact"
                    x-data="{
                        template: 'clinic',
                        samplePatientName: 'Patient',
                        sampleAppointmentDate: @js($previewSampleAppointmentDate),
                        sampleAppointmentTime: @js($previewSampleAppointmentTime),
                        reminderLocationLine: $wire.entangle('previewReminderLocationLine').live,
                        reminderPhoneLine: $wire.entangle('previewReminderPhoneLine').live,
                        savedTherapistName: $wire.entangle('previewReminderTherapistName').live,
                        therapistNameDraft: $wire.entangle('formReminderDisplayName').live,
                        previewLocationLine() {
                            return String(this.reminderLocationLine || '').trim();
                        },
                        previewTherapistName() {
                            const draft = String(this.therapistNameDraft ?? '').trim();

                            if (draft !== '') {
                                return draft;
                            }

                            const saved = String(this.savedTherapistName ?? '').trim();

                            return saved !== '' ? saved : 'Therapist';
                        },
                        previewPhone() {
                            return String(this.reminderPhoneLine || '').trim();
                        },
                    }"
                >
                    <header class="tm-settings-card__head appt-preview-head">
                        <h2 class="tm-settings-card__title">Preview</h2>
                    </header>

                    @if($locations->isNotEmpty())
                        <div class="appt-preview-controls">
                            <label class="appt-preview-select">
                                <span>Preview location</span>
                                <select class="tm-input appt-preview-select__input" wire:model.live="previewLocationId">
                                    @foreach($locations as $location)
                                        <option value="{{ $location->id }}">{{ $location->name }}</option>
                                    @endforeach
                                </select>
                            </label>

                            @if($previewLocation !== null)
                                <div class="appt-template-toggle" role="group" aria-label="Reminder template preview">
                                    <button
                                        type="button"
                                        class="appt-template-toggle__btn"
                                        x-bind:class="{ 'is-selected': template === 'clinic' }"
                                        x-bind:aria-pressed="template === 'clinic'"
                                        x-on:click="template = 'clinic'"
                                    >
                                        Clinic
                                    </button>
                                    <button
                                        type="button"
                                        class="appt-template-toggle__btn"
                                        x-bind:class="{ 'is-selected': template === 'private' }"
                                        x-bind:aria-pressed="template === 'private'"
                                        x-on:click="template = 'private'"
                                    >
                                        Private
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="tm-settings-card__body">
                        @if($previewLocation === null)
                            <div class="appt-location-empty">
                                <h3>Add a clinic location to preview</h3>
                            </div>
                        @else
                            <div class="appt-preview-editor">
                                <x-appointment-reminder-preview />
                            </div>
                        @endif
                    </div>
                </aside>
            @endif
            </div>
        </div>

        <div class="tm-settings-panel" x-show="activeTab === 'security'" x-cloak>
            <div class="tm-settings-workspace tm-settings-workspace--security">
                <div class="tm-settings-main tm-settings-main--narrow">
                    <article class="tm-settings-card">
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Security</h2>
                <p class="tm-settings-card__subtitle">Update your password to keep your account secure.</p>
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
                    </article>
                </div>
            </div>
        </div>

        <div wire:ignore>
            @include('filament.physio.pages.partials.location-form-modal')
        </div>

        <div
            class="tm-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="physio-location-delete-title"
            x-bind:class="{ 'is-open': locationDeleteConfirmOpen, 'tm-overlay--locked': locationDeleteSubmitting }"
            x-cloak
            x-on:click.self="cancelLocationDelete()"
            x-on:keydown.escape.window="locationDeleteConfirmOpen && cancelLocationDelete()"
        >
            <div class="tm-modal tm-modal--confirm tm-modal--alert" wire:click.stop x-on:click.stop>
                <div class="tm-modal__header">
                    <div class="tm-modal__header-main">
                        <span class="tm-modal__alert-icon" aria-hidden="true">!</span>
                        <div>
                            <h2 id="physio-location-delete-title" class="tm-modal__title">Delete location?</h2>
                            <p class="tm-modal__subtitle">This only works when the location is safe to remove.</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="tm-modal__close"
                        x-on:click="cancelLocationDelete()"
                        x-bind:disabled="locationDeleteSubmitting"
                        aria-label="Close"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
                <div class="tm-confirm-body">
                    <p class="tm-confirm-text">
                        Delete <strong x-text="pendingDeleteLocationName"></strong>? Existing guard rails will block deletion if it is the last, default, or has future appointments.
                    </p>
                </div>
                <div class="tm-footer tm-footer--confirm">
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-on:click="cancelLocationDelete()"
                        x-bind:disabled="locationDeleteSubmitting"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="tm-btn tm-btn--danger"
                        x-on:click="confirmLocationDelete()"
                        x-bind:disabled="locationDeleteSubmitting"
                    >
                        <span x-show="! locationDeleteSubmitting">Delete location</span>
                        <span x-show="locationDeleteSubmitting" x-cloak>Deleting...</span>
                    </button>
                </div>
            </div>
        </div>

        <x-settings-save-confirm-modal dialog-id="physio-settings-save-confirm" />

        <x-confirm-modal
            title="Change reminder timing?"
            subtitle="This applies to all patients with upcoming appointments."
            alpine-show="reminderModeConfirmOpen"
            lock-when="reminderModeConfirmSubmitting"
            dialog-id="physio-reminder-mode-confirm"
        >
            <p class="tm-confirm-text">
                <strong class="tm-confirm-name">24 hours before</strong>
                — each patient gets a reminder 24 hours before their appointment.
            </p>
            <p class="tm-confirm-text">
                <strong class="tm-confirm-name">Fixed daily time</strong>
                — every day at this time, for that day's appointments.
            </p>
            <p class="tm-confirm-hint">
                This only updates the form. Click Save to apply it to unsent reminders.
            </p>
            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="reminderModeConfirmSubmitting"
                    x-on:click="cancelReminderModeChange()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="reminderModeConfirmSubmitting"
                    x-on:click="confirmReminderModeChange()"
                >
                    <x-loading.busy-button
                        alpine-busy="reminderModeConfirmSubmitting"
                        idle-label="Change timing"
                        busy-label="Updating…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>

        <x-settings-password-confirm-modal
            dialog-id="physio-settings-password-confirm"
            body="Your new password will replace the current one for this therapist account."
        />

        <x-devices-revoke-confirm-modal dialog-id="physio-devices-revoke-confirm" />
    </div>
</x-filament::page>
