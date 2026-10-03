<div>
<x-form-modal
    :title="$isEditing ? 'Edit appointment' : 'New appointment'"
    :subtitle="$isEditing ? 'Update schedule and session details.' : 'Book a session for one of your patients.'"
    alpine-title="isEditingLocal ? 'Edit appointment' : 'New appointment'"
    alpine-subtitle="isEditingLocal ? 'Update schedule and session details.' : 'Book a session for one of your patients.'"
    alpine-show="appointmentModalOpen"
    alpine-close-method="appointmentDraftAccidentalClose(bookingWire())"
    lock-when="saveAppointmentSubmitting"
    dialog-id="appointment-form"
    :modal-class="($mobileAppointmentPage ?? false) ? 'appt-phone-form' : ''"
    teleport
>
    <form
        wire:ignore.self
        data-appt-form
        x-on:submit.prevent="submitAppointmentForm($el)"
    >
        <x-modal-draft-restored prefix="appointment" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="saveAppointmentSubmitting"
            x-on:input.debounce.400ms="appointmentDraftQueueSave(bookingWire())"
            x-on:change="appointmentDraftQueueSave(bookingWire())"
        >
            <div class="tm-section">
                <p class="tm-section__title">Patient</p>
                <div
                    class="tm-field tm-field--full"
                    x-on:keydown.escape.window="patientPickerOpen = false"
                >
                    <label for="appt-patient" class="tm-label">
                        Patient <span class="tm-required">*</span>
                    </label>
                    <div class="appt-patient-picker">
                        <input
                            id="appt-patient"
                            type="text"
                            placeholder="Search patients or type a walk-in name…"
                            x-model="formDraft.newPatient"
                            value="{{ $newPatient }}"
                            x-on:focus="openPatientPickerMenu()"
                            x-on:input="onAppointmentPatientInput($event)"
                            x-on:keydown="onAppointmentPatientKeydown($event)"
                            x-on:keydown.tab="patientPickerOpen = false"
                            x-on:blur="setTimeout(() => patientPickerOpen = false, 150)"
                            autocomplete="off"
                            required
                            minlength="2"
                            maxlength="150"
                            class="tm-input @error('newPatient') is-invalid @enderror"
                            x-name-capitalize
                            x-bind:data-linked="Number(formDraft.selectedPatientId || 0) > 0 ? '1' : null"
                        >

                        <div
                            class="appt-patient-picker__menu"
                            x-show="showPatientPickerDropdown()"
                            x-cloak
                            x-transition.opacity.duration.100ms
                        >
                            <div
                                class="appt-patient-picker__walkin"
                                x-show="showPatientPickerWalkIn()"
                                x-cloak
                                x-on:mousedown.prevent="useWalkInAppointmentPatient()"
                            >
                                Use “<span x-text="String(formDraft.newPatient || '').trim()"></span>” as walk-in (no profile)
                            </div>

                            <div
                                class="appt-patient-picker__heading"
                                x-show="filteredPatientPickerOptions().length > 0"
                                x-cloak
                                x-text="Number(formDraft.selectedPatientId || 0) > 0 && String(formDraft.newPatient || '').trim() === String(formDraft.selectedPatientLabel || '').trim()
                                    ? 'Your patients'
                                    : (String(formDraft.newPatient || '').trim().length === 0 ? 'Your patients' : 'Matching patients')"
                            ></div>

                            <template x-for="result in filteredPatientPickerOptions()" :key="result.id">
                                <div
                                    class="appt-patient-picker__row"
                                    x-on:mousedown.prevent="selectAppointmentPatient(result)"
                                >
                                    <div class="appt-patient-picker__name" x-text="result.name"></div>
                                    <div
                                        class="appt-patient-picker__phone"
                                        x-show="result.phone"
                                        x-text="result.phone_display || result.phone"
                                    ></div>
                                </div>
                            </template>

                            <div
                                class="appt-patient-picker__empty"
                                x-show="patientPickerOptions().length === 0 && String(formDraft.newPatient || '').trim().length === 0"
                                x-cloak
                            >
                                No patients linked yet — type a walk-in name.
                            </div>

                            <div
                                class="appt-patient-picker__empty"
                                x-show="patientPickerOptions().length > 0 && filteredPatientPickerOptions().length === 0 && ! showPatientPickerWalkIn()"
                                x-cloak
                            >
                                No matching patients.
                            </div>
                        </div>
                    </div>
                    <p class="tm-hint appt-patient-picker__hint">
                        <span x-show="Number(formDraft.selectedPatientId || 0) > 0" x-cloak>
                            Linked to an existing profile — keep typing to switch to a walk-in name.
                        </span>
                        <span x-show="Number(formDraft.selectedPatientId || 0) === 0">
                            Focus to browse your patients, or type to filter / use a walk-in name.
                        </span>
                    </p>
                    @error('newPatient')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="tm-divider"></div>

            <div class="tm-section">
                <p class="tm-section__title">Schedule</p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="appt-date" class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="appt-date"
                            type="date"
                            x-model="formDraft.newDate"
                            required
                            class="tm-input @error('newDate') is-invalid @enderror"
                        >
                        @error('newDate')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label">
                            Time <span class="tm-required">*</span>
                        </span>
                        <div class="appt-time-picker">
                            <input
                                id="appt-time-hour"
                                type="text"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="9"
                                x-model="formDraft.newTimeHour"
                                required
                                pattern="[0-9]{1,2}"
                                aria-label="Hour"
                                class="tm-input appt-time-picker__segment appt-time-picker__segment--hour @error('newTimeHour') is-invalid @enderror @error('newTime') is-invalid @enderror"
                            >
                            <span class="appt-time-picker__separator" aria-hidden="true">:</span>
                            <input
                                id="appt-time-minute"
                                type="text"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="00"
                                x-model="formDraft.newTimeMinute"
                                required
                                pattern="[0-9]{1,2}"
                                aria-label="Minute"
                                class="tm-input appt-time-picker__segment appt-time-picker__segment--minute @error('newTimeMinute') is-invalid @enderror @error('newTime') is-invalid @enderror"
                            >
                            <div
                                class="appt-time-picker__period tm-type-grid"
                                role="group"
                                aria-label="AM or PM"
                            >
                                <button
                                    type="button"
                                    class="tm-choice-btn appt-time-picker__period-btn"
                                    x-bind:class="{ 'is-selected': formDraft.newTimePeriod === 'AM' }"
                                    x-on:click="formDraft.newTimePeriod = 'AM'; typeof appointmentDraftQueueSave === 'function' && appointmentDraftQueueSave(bookingWire())"
                                >AM</button>
                                <button
                                    type="button"
                                    class="tm-choice-btn appt-time-picker__period-btn"
                                    x-bind:class="{ 'is-selected': formDraft.newTimePeriod === 'PM' }"
                                    x-on:click="formDraft.newTimePeriod = 'PM'; typeof appointmentDraftQueueSave === 'function' && appointmentDraftQueueSave(bookingWire())"
                                >PM</button>
                            </div>
                        </div>
                        @error('newTimeHour')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('newTimeMinute')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('newTimePeriod')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('newTime')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="appt-dur" class="tm-label">
                            Duration (minutes) <span class="tm-required">*</span>
                        </label>
                        <input
                            id="appt-dur"
                            type="number"
                            x-model="formDraft.newDuration"
                            min="{{ $this->getDurationMin() }}"
                            max="{{ $this->getDurationMax() }}"
                            step="1"
                            required
                            inputmode="numeric"
                            placeholder="e.g. 45"
                            class="tm-input @error('newDuration') is-invalid @enderror"
                        >
                        @error('newDuration')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    @include('filament.physio.partials.appointment-location-toggle', [
                        'locationTypeProperty' => 'newLocationType',
                        'locationIdProperty' => 'newTherapistLocationId',
                        'locationIdValue' => $newTherapistLocationId,
                        'alpineLocationType' => 'formDraft.newLocationType',
                        'alpineLocationId' => 'formDraft.newTherapistLocationId',
                        'draftSaveMethod' => 'appointmentDraftQueueSave',
                        'selectId' => 'appt-location-id',
                        'locations' => $this->therapistLocations,
                        'locationTypeErrorKey' => 'newLocationType',
                        'locationIdErrorKey' => 'newTherapistLocationId',
                        'requiresClinicLocation' => $this->requiresClinicLocationSelection(),
                    ])
                </div>
            </div>

            <div class="tm-divider"></div>

            <div class="tm-section">
                <p class="tm-section__title">Appointment type</p>
                <div class="tm-field tm-field--full">
                    <div
                        class="tm-type-grid tm-type-grid--quad @error('newType') is-invalid @enderror"
                        role="radiogroup"
                        aria-label="Appointment type"
                    >
                        @foreach (\App\Domains\Appointments\Enums\AppointmentType::cases() as $typeCase)
                            <button
                                type="button"
                                class="tm-choice-btn"
                                x-bind:class="{ 'is-selected': formDraft.newType === @js($typeCase->value) }"
                                x-on:click="formDraft.newType = @js($typeCase->value); typeof appointmentDraftQueueSave === 'function' && appointmentDraftQueueSave(bookingWire())"
                                role="radio"
                                x-bind:aria-checked="formDraft.newType === @js($typeCase->value) ? 'true' : 'false'"
                            >{{ $typeCase->label() }}</button>
                        @endforeach
                    </div>
                    @error('newType')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="tm-divider"></div>

            <div class="tm-section pb-1">
                <p class="tm-section__title">Notes</p>
                <div class="tm-field tm-field--full">
                    <label for="appt-notes" class="tm-label">Pre-session notes</label>
                    <textarea
                        id="appt-notes"
                        x-model="formDraft.newNotes"
                        rows="2"
                        maxlength="5000"
                        placeholder="Pre-session notes or reminders…"
                        class="tm-input tm-input--textarea @error('newNotes') is-invalid @enderror"
                    ></textarea>
                    @error('newNotes')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>
        </fieldset>

        @if ($capacityWarning)
            <div class="tm-alert tm-alert--warn" role="alert" data-capacity-warning>
                <p class="tm-alert__title"><strong>This time is already full for online booking.</strong></p>
                <p>
                    This location takes {{ $capacityWarning['capacity'] }} {{ \Illuminate\Support\Str::plural('patient', $capacityWarning['capacity']) }} at a time.
                    Right now {{ $capacityWarning['appointments'] }} {{ \Illuminate\Support\Str::plural('appointment', $capacityWarning['appointments']) }}
                    @if ($capacityWarning['holds'] > 0)
                        and {{ $capacityWarning['holds'] }} waiting {{ \Illuminate\Support\Str::plural('request', $capacityWarning['holds']) }}
                    @endif
                    overlap it. If you save anyway, waiting requests that no longer fit are marked as conflicts and cannot be accepted.
                </p>
                <div class="tm-footer">
                    <button type="button" class="tm-btn tm-btn--cancel" wire:click="dismissCapacityWarning">Change the time</button>
                    <button type="button" class="tm-btn tm-btn--primary" wire:click="saveAppointmentAnyway" wire:loading.attr="disabled">Save anyway</button>
                </div>
            </div>
        @endif

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="saveAppointmentSubmitting"
                x-on:click="if (!saveAppointmentSubmitting) appointmentDraftCancel(bookingWire())"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="saveAppointmentSubmitting">
                <x-loading.busy-button
                    alpine-busy="saveAppointmentSubmitting"
                    idle-label-alpine="isEditingLocal ? 'Save changes' : 'Save appointment'"
                    idle-label="Save appointment"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
</div>
