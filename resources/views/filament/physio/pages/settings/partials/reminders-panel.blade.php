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
                                        aria-describedby="reminder-time-zone-hint"
                                        required
                                    />
                                </label>
                                <span id="reminder-time-zone-hint" class="tm-hint">In your practice time zone: {{ $practiceTimezoneLabel }}</span>
                            @endif
                            @error('formReminderMode')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
                            @error('formReminderTime')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
                        </div>

                        <div class="appt-reminder-field">
                            <label for="reminder-display-name" class="tm-label">
                                Name on the message
                                <x-ui.info-tip label="About the name on the message">Saved to your profile; shown as therapist name in appointment reminders.</x-ui.info-tip>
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

                <aside
                    wire:key="appt-preview-{{ $previewLocationId }}-{{ md5($previewReminderLocationLine.$previewReminderPhoneLine.$previewReminderTherapistName) }}"
                    class="tm-settings-card appt-preview-card tm-settings-card--compact"
                    x-data="{
                        template: 'clinic',
                        lang: 'en',
                        samplePatientName: 'Patient',
                        sampleAppointmentDate: @js($previewSampleAppointmentDate),
                        sampleAppointmentTime: @js($previewSampleAppointmentTime),
                        sampleAppointmentDateAr: @js($previewSampleAppointmentDateAr),
                        sampleAppointmentTimeAr: @js($previewSampleAppointmentTimeAr),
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
                                {{-- Twilio only: under Meta patients get one bilingual message, so there is one bubble. --}}
                                @unless($metaReminderPreview)
                                <div class="appt-template-toggle appt-lang-toggle" role="group" aria-label="Preview language">
                                    <button
                                        type="button"
                                        class="appt-template-toggle__btn"
                                        x-bind:class="{ 'is-selected': lang === 'en' }"
                                        x-bind:aria-pressed="lang === 'en'"
                                        x-on:click="lang = 'en'"
                                    >
                                        English
                                    </button>
                                    <button
                                        type="button"
                                        class="appt-template-toggle__btn"
                                        x-bind:class="{ 'is-selected': lang === 'ar' }"
                                        x-bind:aria-pressed="lang === 'ar'"
                                        x-on:click="lang = 'ar'"
                                        lang="ar"
                                    >
                                        العربية
                                    </button>
                                </div>
                                @endunless
                            @endif
                        </div>
                    @endif

                    <div class="tm-settings-card__body">
                        @if($previewLocation === null)
                            <x-ui.empty-state
                                title="Add a clinic location to preview"
                                icon="map-pin"
                                size="compact"
                            />
                        @else
                            <div class="appt-preview-editor">
                                <p class="tm-hint appt-preview-note">Patients receive both languages in one message.</p>
                                <x-appointment-reminder-preview :meta="$metaReminderPreview" />
                            </div>
                        @endif
                    </div>
                </aside>
            @endif
