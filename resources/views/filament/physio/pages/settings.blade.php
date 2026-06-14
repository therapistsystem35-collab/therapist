<x-filament::page>
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <style>
        .stg-bar-track {
            width: 100%;
            height: 8px;
            background: #e5e7eb;
            border-radius: 99px;
            overflow: hidden;
            margin-top: 8px;
        }
        .stg-bar-fill {
            height: 100%;
            border-radius: 99px;
            transition: width 0.3s ease;
        }
        .stg-bar-fill.normal  { background: #1a7abf; }
        .stg-bar-fill.warning { background: #d97706; }
        .stg-bar-fill.full    { background: #dc2626; }

        .stg-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 99px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .stg-badge.normal  { background: #f0fdf4; color: #16a34a; }
        .stg-badge.warning { background: #fffbeb; color: #d97706; }
        .stg-badge.full    { background: #fef2f2; color: #dc2626; }

        .stg-stat-label {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #9ca3af;
            margin: 0 0 4px;
        }
        .stg-stat-value {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
            margin: 0;
        }

        .stg-alert {
            margin-top: 14px;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
        }
        .stg-alert.warning {
            background: #fffbeb;
            color: #92400e;
            border: 1px solid #fde68a;
        }
        .stg-alert.full {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        @media (max-width: 640px) {
            .stg-stats-row { flex-direction: column; gap: 12px; }
            .stg-usage-row { flex-direction: column; align-items: flex-start; gap: 8px; }
        }
    </style>

    @php
        $tabs = [
            'profile' => 'Profile',
            'clinic' => 'Clinic',
            'appointments' => 'Appointments',
            'hours' => 'Working Hours',
            'notifications' => 'Notifications',
            'security' => 'Security',
        ];
        $dayLabels = [
            'monday' => 'Monday',
            'tuesday' => 'Tuesday',
            'wednesday' => 'Wednesday',
            'thursday' => 'Thursday',
            'friday' => 'Friday',
            'saturday' => 'Saturday',
            'sunday' => 'Sunday',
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

            setTab(tab) {
                this.activeTab = tab;
            },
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
        <header class="tm-settings-page__header">
            <div>
                <h1 class="tm-settings-page__title">Settings</h1>
                <p class="tm-settings-page__subtitle">
                    Manage your account, scheduling preferences, and system settings.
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
                        <label for="profile-full-name" class="tm-label">
                            Full name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="profile-full-name"
                            type="text"
                            class="tm-input @error('formProfile.full_name') is-invalid @enderror"
                            required
                            maxlength="120"
                            wire:model.blur="formProfile.full_name"
                        />
                        @error('formProfile.full_name')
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
                            wire:model.blur="formProfile.email"
                        />
                        @error('formProfile.email')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="profile-phone" class="tm-label">Phone</label>
                        <input
                            id="profile-phone"
                            type="tel"
                            class="tm-input @error('formProfile.phone') is-invalid @enderror"
                            maxlength="30"
                            wire:model.blur="formProfile.phone"
                        />
                        @error('formProfile.phone')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <span class="tm-label">Profile photo</span>
                        <input type="file" class="tm-input" disabled />
                        <p class="tm-field-hint">Upload coming soon</p>
                    </div>
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="tm-btn tm-btn--primary">Save changes</button>
                </div>
            </form>
        </div>

        {{-- STORAGE WIDGET — Profile tab --}}
        @if(isset($storageStats))
        <div style="background:#ffffff; border:1px solid #e5e7eb;
                    border-radius:12px; padding:24px; margin-top:24px;">

            {{-- Section header --}}
            <h3 style="font-size:13px; font-weight:700; color:#1a7abf;
                       letter-spacing:0.06em; text-transform:uppercase; margin:0 0 16px;">
                STORAGE
            </h3>

            {{-- Usage bar row --}}
            <div class="stg-usage-row"
                 style="display:flex; align-items:center; gap:16px;">
                <div style="flex:1;">
                    <div style="display:flex; align-items:center;
                                justify-content:space-between; margin-bottom:4px;">
                        <span style="font-size:13px; color:#374151; font-weight:500;">
                            {{ $storageStats['used_label'] }}
                        </span>
                        <span style="font-size:13px; font-weight:700; color:#111827;">
                            {{ $storageStats['used_percent'] }}%
                        </span>
                    </div>
                    <div class="stg-bar-track">
                        <div class="stg-bar-fill {{ $storageStats['status'] }}"
                             style="width: {{ $storageStats['used_percent'] }}%;">
                        </div>
                    </div>
                </div>
                <div style="flex-shrink:0;">
                    <span class="stg-badge {{ $storageStats['status'] }}">
                        {{ strtoupper($storageStats['status']) }}
                    </span>
                </div>
            </div>

            {{-- Stats row --}}
            <div class="stg-stats-row"
                 style="display:flex; gap:32px; margin-top:20px;
                        padding-top:16px; border-top:1px solid #f3f4f6;">
                <div>
                    <p class="stg-stat-label">USED</p>
                    <p class="stg-stat-value">
                        {{ $storageStats['quota_mb'] >= 1024
                            ? round($storageStats['used_bytes'] / 1073741824, 1) . ' GB'
                            : round($storageStats['used_bytes'] / 1048576, 1) . ' MB' }}
                    </p>
                </div>
                <div>
                    <p class="stg-stat-label">FILES</p>
                    <p class="stg-stat-value">
                        {{ number_format($storageStats['file_count']) }}
                    </p>
                </div>
                <div>
                    <p class="stg-stat-label">REMAINING</p>
                    <p class="stg-stat-value">{{ $storageStats['remaining_label'] }}</p>
                </div>
                <div>
                    <p class="stg-stat-label">QUOTA</p>
                    <p class="stg-stat-value">
                        {{ $storageStats['quota_mb'] >= 1024
                            ? round($storageStats['quota_mb'] / 1024, 1) . ' GB'
                            : $storageStats['quota_mb'] . ' MB' }}
                    </p>
                </div>
            </div>

            {{-- Warning / full alert --}}
            @if($storageStats['status'] === 'warning')
                <div class="stg-alert warning">
                    ⚠️ You are approaching your storage limit.
                    Contact your administrator to increase your quota.
                </div>
            @elseif($storageStats['status'] === 'full')
                <div class="stg-alert full">
                    🚫 Your storage is full. New file uploads are blocked.
                    Contact your administrator to increase your quota.
                </div>
            @endif

        </div>
        @endif
        </div>

        <div class="tm-settings-card" x-show="activeTab === 'clinic'" x-cloak>
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Clinic information</h2>
            </header>
            <form
                class="tm-settings-card__body"
                x-on:submit.prevent="requestSettingsSave('saveClinic', 'Clinic information', $el)"
            >
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="clinic-name" class="tm-label">
                            Clinic name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="clinic-name"
                            type="text"
                            class="tm-input @error('formClinic.clinic_name') is-invalid @enderror"
                            required
                            maxlength="120"
                            wire:model.blur="formClinic.clinic_name"
                        />
                        @error('formClinic.clinic_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="clinic-address" class="tm-label">Clinic address</label>
                        <input
                            id="clinic-address"
                            type="text"
                            class="tm-input @error('formClinic.clinic_address') is-invalid @enderror"
                            maxlength="255"
                            wire:model.blur="formClinic.clinic_address"
                        />
                        @error('formClinic.clinic_address')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="clinic-phone" class="tm-label">Clinic phone</label>
                        <input
                            id="clinic-phone"
                            type="tel"
                            class="tm-input @error('formClinic.clinic_phone') is-invalid @enderror"
                            maxlength="30"
                            wire:model.blur="formClinic.clinic_phone"
                        />
                        @error('formClinic.clinic_phone')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="clinic-email" class="tm-label">Clinic email</label>
                        <input
                            id="clinic-email"
                            type="email"
                            class="tm-input @error('formClinic.clinic_email') is-invalid @enderror"
                            maxlength="255"
                            wire:model.blur="formClinic.clinic_email"
                        />
                        @error('formClinic.clinic_email')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field tm-field--full">
                        <span class="tm-label">Clinic logo</span>
                        <input type="file" class="tm-input" disabled />
                        <p class="tm-field-hint">Upload coming soon</p>
                    </div>
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="tm-btn tm-btn--primary">Save changes</button>
                </div>
            </form>
        </div>

        <div class="tm-settings-card" x-show="activeTab === 'appointments'" x-cloak>
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Appointment settings</h2>
            </header>
            <form
                class="tm-settings-card__body"
                x-on:submit.prevent="requestSettingsSave('saveAppointments', 'Appointment settings', $el)"
            >
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="session-duration" class="tm-label">
                            Default session duration <span class="tm-required">*</span>
                        </label>
                        <select
                            id="session-duration"
                            class="tm-input @error('formAppointments.session_duration') is-invalid @enderror"
                            required
                            wire:model.blur="formAppointments.session_duration"
                        >
                            <option value="30">30 minutes</option>
                            <option value="45">45 minutes</option>
                            <option value="60">60 minutes</option>
                        </select>
                        @error('formAppointments.session_duration')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="session-buffer" class="tm-label">
                            Buffer between sessions <span class="tm-required">*</span>
                        </label>
                        <select
                            id="session-buffer"
                            class="tm-input @error('formAppointments.session_buffer') is-invalid @enderror"
                            required
                            wire:model.blur="formAppointments.session_buffer"
                        >
                            <option value="5">5 minutes</option>
                            <option value="10">10 minutes</option>
                            <option value="15">15 minutes</option>
                        </select>
                        @error('formAppointments.session_buffer')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field tm-field--full">
                        <span class="tm-label">Allow overlapping sessions</span>
                        <p class="tm-field-hint tm-field-hint--tight">
                            Control whether multiple sessions can be scheduled at the same time.
                        </p>
                        <label class="tm-toggle" for="allow-overlap">
                            <input
                                id="allow-overlap"
                                type="checkbox"
                                wire:model.live="formAppointments.allow_overlap"
                            />
                            <span class="tm-toggle__track" aria-hidden="true"></span>
                            <span class="tm-toggle__text">Enable</span>
                        </label>
                    </div>
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="tm-btn tm-btn--primary">Save changes</button>
                </div>
            </form>
        </div>

        <div class="tm-settings-card" x-show="activeTab === 'hours'" x-cloak>
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Working hours</h2>
            </header>
            <form
                class="tm-settings-card__body"
                x-on:submit.prevent="requestSettingsSave('saveWorkingHours', 'Working hours', $el)"
            >
                <div class="tm-settings-hours">
                    @foreach ($dayLabels as $dayKey => $dayLabel)
                        <div class="tm-settings-hours__row">
                            <div class="tm-settings-hours__day">{{ $dayLabel }}</div>
                            <div class="tm-settings-hours__controls">
                                <label class="tm-toggle" for="hours-enabled-{{ $dayKey }}">
                                    <input
                                        id="hours-enabled-{{ $dayKey }}"
                                        type="checkbox"
                                        wire:model.live="formWorkingHours.{{ $dayKey }}.enabled"
                                    />
                                    <span class="tm-toggle__track" aria-hidden="true"></span>
                                    <span class="tm-toggle__text">Open</span>
                                </label>
                                <input
                                    type="time"
                                    class="tm-input"
                                    wire:model.blur="formWorkingHours.{{ $dayKey }}.start"
                                />
                                <span class="tm-settings-hours__dash">to</span>
                                <input
                                    type="time"
                                    class="tm-input"
                                    wire:model.blur="formWorkingHours.{{ $dayKey }}.end"
                                />
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="tm-btn tm-btn--primary">Save changes</button>
                </div>
            </form>
        </div>

        <div class="tm-settings-card" x-show="activeTab === 'notifications'" x-cloak>
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Notification settings</h2>
            </header>
            <form
                class="tm-settings-card__body"
                x-on:submit.prevent="requestSettingsSave('saveNotifications', 'Notification settings', $el)"
            >
                <div class="tm-settings-toggle-list">
                    <div class="tm-settings-toggle-row">
                        <div>
                            <p class="tm-settings-toggle-row__title">Notify when appointment added</p>
                            <p class="tm-field-hint">Receive an alert when a new appointment is scheduled.</p>
                        </div>
                        <label class="tm-toggle" for="notif-added">
                            <input id="notif-added" type="checkbox" wire:model.live="formNotifications.appointment_added" />
                            <span class="tm-toggle__track" aria-hidden="true"></span>
                            <span class="tm-toggle__text">On</span>
                        </label>
                    </div>
                    <div class="tm-settings-toggle-row">
                        <div>
                            <p class="tm-settings-toggle-row__title">Notify when appointment cancelled</p>
                            <p class="tm-field-hint">Stay informed when patients cancel sessions.</p>
                        </div>
                        <label class="tm-toggle" for="notif-cancelled">
                            <input id="notif-cancelled" type="checkbox" wire:model.live="formNotifications.appointment_cancelled" />
                            <span class="tm-toggle__track" aria-hidden="true"></span>
                            <span class="tm-toggle__text">On</span>
                        </label>
                    </div>
                    <div class="tm-settings-toggle-row">
                        <div>
                            <p class="tm-settings-toggle-row__title">Notify for upcoming sessions</p>
                            <p class="tm-field-hint">Send reminders ahead of scheduled sessions.</p>
                        </div>
                        <label class="tm-toggle" for="notif-upcoming">
                            <input id="notif-upcoming" type="checkbox" wire:model.live="formNotifications.upcoming_sessions" />
                            <span class="tm-toggle__track" aria-hidden="true"></span>
                            <span class="tm-toggle__text">On</span>
                        </label>
                    </div>
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="tm-btn tm-btn--primary">Save changes</button>
                </div>
            </form>
        </div>

        <div class="tm-settings-card" x-show="activeTab === 'security'" x-cloak>
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Security</h2>
            </header>
            <form
                class="tm-settings-card__body"
                x-on:submit.prevent="requestSettingsSave('saveSecurity', 'Security', $el)"
            >
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="current-password" class="tm-label">
                            Current password <span class="tm-required">*</span>
                        </label>
                        <input
                            id="current-password"
                            type="password"
                            class="tm-input @error('formSecurity.current_password') is-invalid @enderror"
                            required
                            minlength="8"
                            autocomplete="current-password"
                            wire:model.blur="formSecurity.current_password"
                        />
                        @error('formSecurity.current_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="new-password" class="tm-label">
                            New password <span class="tm-required">*</span>
                        </label>
                        <input
                            id="new-password"
                            type="password"
                            class="tm-input @error('formSecurity.new_password') is-invalid @enderror"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            wire:model.blur="formSecurity.new_password"
                        />
                        @error('formSecurity.new_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="confirm-password" class="tm-label">
                            Confirm password <span class="tm-required">*</span>
                        </label>
                        <input
                            id="confirm-password"
                            type="password"
                            class="tm-input @error('formSecurity.confirm_password') is-invalid @enderror"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            wire:model.blur="formSecurity.confirm_password"
                        />
                        @error('formSecurity.confirm_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="tm-btn tm-btn--primary">Change password</button>
                </div>
            </form>
        </div>

        <x-settings-save-confirm-modal dialog-id="physio-settings-save-confirm" />
    </div>
</x-filament::page>
