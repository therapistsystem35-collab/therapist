            <div class="tm-settings-workspace tm-settings-workspace--profile">
                <section class="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-profile-heading" x-show="activeTab === 'profile'" x-cloak>
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-profile-heading" class="tm-settings-sheet__title">Profile</h2>
                        <p class="tm-settings-sheet__lede">Name and contact details used on patient records and reminders.</p>
                    </header>
                        <div class="tm-settings-sheet__body tm-settings-sheet__body--photo">
                            @livewire(\App\Filament\Physio\Livewire\PhysioProfilePhoto::class, key('physio-profile-photo'))
                        </div>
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
                                            <span class="tm-error" role="alert">{{ $message }}</span>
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
                                            <span class="tm-error" role="alert">{{ $message }}</span>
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
                                            <span class="tm-error" role="alert">{{ $message }}</span>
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
                                            <span class="tm-error" role="alert">{{ $message }}</span>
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
                                            <span class="tm-error" role="alert">{{ $message }}</span>
                                        @enderror
                                    </div>

                                    <div class="tm-field">
                                        <label for="profile-phone" class="tm-label">
                                            Phone <span class="tm-required">*</span>
                                        </label>
                                        <x-phone-country-input id="profile-phone" model="formProfile.phone" :value="$formProfile['phone'] ?? ''" class="tm-input @error('formProfile.phone') is-invalid @enderror" blur />
                                        @error('formProfile.phone')
                                            <span class="tm-error" role="alert">{{ $message }}</span>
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

                <section class="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-currency-heading" x-show="activeTab === 'practice'" x-cloak>
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-currency-heading" class="tm-settings-sheet__title">Currency</h2>
                        <p class="tm-settings-sheet__lede">Used to convert USD amounts to Lebanese pounds.</p>
                    </header>
                    <form
                        class="tm-settings-sheet__body"
                        x-on:submit.prevent="requestSettingsSave('saveCurrency', 'Currency', $el)"
                    >
                        <div class="tm-field">
                            <label for="settings-lbp-rate" class="tm-label">
                                LBP rate
                                <span class="tm-required">*</span>
                                <x-ui.info-tip label="About the LBP rate">How many Lebanese pounds equal 1 USD (1 USD = ? L.L).</x-ui.info-tip>
                            </label>
                            <div class="tm-inline-save">
                                <div class="tm-inline-save__control tm-inline-save__control--short">
                                    <span class="tm-inline-save__prefix" aria-hidden="true">1 USD =</span>
                                    <input
                                        id="settings-lbp-rate"
                                        type="text"
                                        inputmode="numeric"
                                        class="tm-input tm-input--with-prefix @error('formLbpRate') is-invalid @enderror"
                                        required
                                        placeholder="e.g. 89,500"
                                        x-init="$el.value = $wire.formLbpRate"
                                        x-effect="$el.value = $wire.formLbpRate"
                                        x-on:input="onLbpRateInput($event)"
                                        x-on:blur="onLbpRateBlur($event)"
                                    >
                                    <span class="tm-inline-save__suffix" aria-hidden="true">L.L</span>
                                </div>
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save rate</span>
                                </button>
                            </div>
                            @error('formLbpRate')
                                <span class="tm-error" role="alert">{{ $message }}</span>
                            @enderror
                        </div>
                    </form>
                </section>

                <section class="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-timezone-heading" x-show="activeTab === 'practice'" x-cloak>
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-timezone-heading" class="tm-settings-sheet__title">Time zone</h2>
                        <p class="tm-settings-sheet__lede">Sets when reminders are sent.</p>
                    </header>
                    <form
                        class="tm-settings-sheet__body"
                        x-on:submit.prevent="requestSettingsSave('saveTimezone', 'Practice time zone', $el)"
                    >
                        <div class="tm-field">
                            <label for="settings-timezone" class="tm-label">
                                Practice time zone <span class="tm-required">*</span>
                                <x-ui.info-tip label="About the practice time zone">Choose where your patients are, not where you currently are. Changing it never changes appointment times. Reminders for all scheduled appointments will be sent according to the new time zone.</x-ui.info-tip>
                            </label>
                            <div class="tm-inline-save">
                                <div class="tm-inline-save__control">
                                    <x-practice-timezone-input
                                        id="settings-timezone"
                                        model="formTimezone"
                                        :value="$formTimezone"
                                        button-class="tm-input @error('formTimezone') is-invalid @enderror"
                                    />
                                </div>
                                <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                                    <span class="pcd-btn__label">Save time zone</span>
                                </button>
                            </div>
                            @error('formTimezone')
                                <span class="tm-error" role="alert">{{ $message }}</span>
                            @enderror
                            <p class="tm-hint tm-hint--readable">Appointments and reminders are scheduled in this zone. Changing it never moves existing appointments.</p>
                        </div>
                    </form>
                </section>

                @if(isset($storageStats))
                    <section class="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-storage-heading" x-show="activeTab === 'practice'" x-cloak>
                        <header class="tm-settings-sheet__head">
                            <h2 id="settings-storage-heading" class="tm-settings-sheet__title">Storage</h2>
                            <p class="tm-settings-sheet__lede">Patient files and documents uploaded to your account.</p>
                        </header>
                        <div class="tm-settings-sheet__pane">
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

                            <div class="stg-stats-row stg-stats-row--compact">
                                <div class="stg-stat-tile">
                                    <p class="stg-stat-label">Used</p>
                                    <p class="stg-stat-value">
                                        {{ \App\Core\Support\ByteFormatter::compact((int) $storageStats['used_bytes']) }}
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
                        </div>
                    </section>
                @endif

                <section class="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-devices-heading" x-show="activeTab === 'security'" x-cloak>
                    <header class="tm-settings-sheet__head">
                        <h2 id="settings-devices-heading" class="tm-settings-sheet__title">Devices</h2>
                        <p class="tm-settings-sheet__lede">
                            @if(count($devices) > 0)
                                {{ count($devices) }} active {{ count($devices) === 1 ? 'device' : 'devices' }} — sign out devices you no longer use.
                            @else
                                Browsers and devices currently signed in to your account.
                            @endif
                        </p>
                    </header>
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
                </section>
            </div>
