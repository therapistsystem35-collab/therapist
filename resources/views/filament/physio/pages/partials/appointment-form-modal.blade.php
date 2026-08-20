<x-form-modal
    :title="$isEditing ? 'Edit appointment' : 'New appointment'"
    :subtitle="$isEditing ? 'Update schedule and session details.' : 'Book a session for one of your patients.'"
    alpine-show="appointmentModalOpen"
    alpine-close-method="appointmentDraftAccidentalClose($wire)"
    lock-when="saveAppointmentSubmitting"
    dialog-id="appointment-form"
>
    <form wire:ignore
        x-on:submit.prevent="
            if (saveAppointmentSubmitting) return;
            if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
                window.theralinkSyncFormFieldsToWire($wire, $el, {
                    '#appt-date': 'newDate',
                    '#appt-time-hour': 'newTimeHour',
                    '#appt-time-minute': 'newTimeMinute',
                    '#appt-dur': 'newDuration',
                    '#appt-notes': 'newNotes',
                    '#appt-patient': 'newPatient',
                });
            }
            if (! $el.reportValidity()) return;
            saveAppointmentSubmitting = true;
            $wire.saveAppointment().finally(() => { saveAppointmentSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="appointment" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="saveAppointmentSubmitting"
            x-on:input.debounce.400ms="appointmentDraftQueueSave($wire)"
            x-on:change="appointmentDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Patient</p>
                @if ($isEditing)
                    <div class="tm-field tm-field--full">
                        <div class="tm-prefill-card">
                            <div class="tm-prefill-card__body">
                                <div class="tm-prefill-card__name">
                                    {{ $editingPatientName !== '' ? $editingPatientName : '—' }}
                                </div>
                            </div>
                        </div>
                        <p class="tm-hint" style="margin:0.35rem 0 0;font-size:0.75rem;">
                            Patient cannot be changed on an existing appointment.
                        </p>
                    </div>
                @else
                    <div
                        class="tm-field tm-field--full"
                        wire:key="appt-patient-picker"
                        x-data="{
                            open: false,
                            draft: @js($newPatient),
                            init() {
                                this.draft = this.$wire.newPatient || '';
                                this.$wire.$watch('newPatient', (value) => {
                                    this.draft = value ?? '';
                                });
                            },
                            options() {
                                return this.$wire.patientPickerOptions || [];
                            },
                            filtered() {
                                const q = String(this.draft || '').trim().toLowerCase();
                                const opts = this.options();
                                if (! q) {
                                    return opts;
                                }
                                const qDigits = q.replace(/\D/g, '');
                                return opts.filter((p) => {
                                    const name = String(p.name || '').toLowerCase();
                                    const phoneDigits = String(p.phone || '').replace(/\D/g, '');
                                    return name.includes(q)
                                        || (qDigits.length >= 2 && phoneDigits.includes(qDigits));
                                });
                            },
                            showWalkIn() {
                                return String(this.draft || '').trim().length >= 2
                                    && Number(this.$wire.selectedPatientId || 0) === 0;
                            },
                            showDropdown() {
                                return this.open && (
                                    this.filtered().length > 0
                                    || this.showWalkIn()
                                    || this.options().length === 0
                                );
                            },
                            async onFocus() {
                                this.open = true;
                                await this.$wire.openPatientPicker();
                            },
                            onInput(event) {
                                this.draft = event.target.value;
                                this.open = true;
                            },
                        }"
                        x-on:keydown.escape.window="open = false"
                    >
                        <label for="appt-patient" class="tm-label">
                            Patient <span class="tm-required">*</span>
                        </label>
                        <div class="appt-patient-picker">
                            <input
                                id="appt-patient"
                                type="text"
                                placeholder="Search patients or type a walk-in name…"
                                wire:model.live.debounce.300ms="newPatient"
                                x-on:focus="onFocus()"
                                x-on:input="onInput($event)"
                                x-on:keydown.tab="open = false"
                                x-on:blur="setTimeout(() => open = false, 150)"
                                autocomplete="off"
                                required
                                minlength="2"
                                maxlength="150"
                                class="tm-input @error('newPatient') is-invalid @enderror"
                                @if(strlen($newPatient) >= 2 && $selectedPatientId > 0)
                                    data-linked="1"
                                @endif
                            >

                            <div
                                class="appt-patient-picker__menu"
                                x-show="showDropdown()"
                                x-cloak
                                x-transition.opacity.duration.100ms
                            >
                                <div
                                    class="appt-patient-picker__walkin"
                                    x-show="showWalkIn()"
                                    x-cloak
                                    wire:click="useWalkInPatientName"
                                    x-on:click="open = false"
                                >
                                    Use “<span x-text="String(draft || '').trim()"></span>” as walk-in (no profile)
                                </div>

                                <div
                                    class="appt-patient-picker__heading"
                                    x-show="filtered().length > 0"
                                    x-cloak
                                    x-text="String(draft || '').trim().length === 0 ? 'Your patients' : 'Matching patients'"
                                ></div>

                                <template x-for="result in filtered()" :key="result.id">
                                    <div
                                        class="appt-patient-picker__row"
                                        x-on:mousedown.prevent="
                                            $wire.selectPatient(result.id, result.name);
                                            open = false;
                                        "
                                    >
                                        <div class="appt-patient-picker__name" x-text="result.name"></div>
                                        <div
                                            class="appt-patient-picker__phone"
                                            x-show="result.phone"
                                            x-text="result.phone"
                                        ></div>
                                    </div>
                                </template>

                                <div
                                    class="appt-patient-picker__empty"
                                    x-show="options().length === 0 && String(draft || '').trim().length === 0"
                                    x-cloak
                                >
                                    No patients linked yet — type a walk-in name.
                                </div>

                                <div
                                    class="appt-patient-picker__empty"
                                    x-show="options().length > 0 && filtered().length === 0 && ! showWalkIn()"
                                    x-cloak
                                >
                                    No matching patients.
                                </div>
                            </div>
                        </div>
                        <p class="tm-hint appt-patient-picker__hint">
                            @if ($selectedPatientId > 0)
                                Linked to an existing profile — keep typing to switch to a walk-in name.
                            @else
                                Focus to browse your patients, or type to filter / use a walk-in name.
                            @endif
                        </p>
                        @error('newPatient')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                @endif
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
                            wire:model.blur="newDate"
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
                        <div style="display:grid;grid-template-columns:3.25rem auto 3.25rem minmax(0,1fr);gap:0.35rem;align-items:center;">
                            <input
                                id="appt-time-hour"
                                type="text"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="9"
                                wire:model.blur="newTimeHour"
                                required
                                pattern="[0-9]{1,2}"
                                aria-label="Hour"
                                class="tm-input @error('newTimeHour') is-invalid @enderror @error('newTime') is-invalid @enderror"
                                style="text-align:center;padding-left:0.5rem;padding-right:0.5rem;"
                            >
                            <span style="text-align:center;color:#6b7280;font-weight:600;">:</span>
                            <input
                                id="appt-time-minute"
                                type="text"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="00"
                                wire:model.blur="newTimeMinute"
                                required
                                pattern="[0-9]{1,2}"
                                aria-label="Minute"
                                class="tm-input @error('newTimeMinute') is-invalid @enderror @error('newTime') is-invalid @enderror"
                                style="text-align:center;padding-left:0.5rem;padding-right:0.5rem;"
                            >
                            <div
                                class="tm-type-grid"
                                style="grid-template-columns:1fr 1fr;gap:0.35rem;margin:0;"
                                role="group"
                                aria-label="AM or PM"
                                x-data="{ period: @entangle('newTimePeriod').live }"
                            >
                                <button
                                    type="button"
                                    class="tm-choice-btn"
                                    x-bind:class="{ 'is-selected': period === 'AM' }"
                                    x-on:click="period = 'AM'; typeof $root.appointmentDraftQueueSave === 'function' && $root.appointmentDraftQueueSave($wire)"
                                    style="min-height:40px;padding:0.35rem 0.5rem;font-size:0.8125rem;"
                                >AM</button>
                                <button
                                    type="button"
                                    class="tm-choice-btn"
                                    x-bind:class="{ 'is-selected': period === 'PM' }"
                                    x-on:click="period = 'PM'; typeof $root.appointmentDraftQueueSave === 'function' && $root.appointmentDraftQueueSave($wire)"
                                    style="min-height:40px;padding:0.35rem 0.5rem;font-size:0.8125rem;"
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
                            wire:model.blur="newDuration"
                            min="{{ $this->getDurationMin() }}"
                            max="{{ $this->getDurationMax() }}"
                            step="1"
                            required
                            inputmode="numeric"
                            placeholder="e.g. 45"
                            class="tm-input @error('newDuration') is-invalid @enderror"
                        >
                        <p class="tm-hint" style="margin:0.35rem 0 0;font-size:0.75rem;">
                            Enter any duration between {{ $this->getDurationMin() }} and {{ $this->getDurationMax() }} minutes.
                        </p>
                        @error('newDuration')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label">
                            Location <span class="tm-required">*</span>
                        </span>
                        <div
                            class="tm-type-grid appt-loc-toggle @error('newLocationType') is-invalid @enderror"
                            role="radiogroup"
                            aria-label="Appointment location"
                            x-data="{ locationType: @entangle('newLocationType').live }"
                        >
                            @foreach (\App\Domains\Appointments\Enums\AppointmentLocationType::cases() as $locationCase)
                                <button
                                    type="button"
                                    class="tm-choice-btn appt-loc-toggle__btn appt-loc-toggle__btn--{{ $locationCase->value }}"
                                    x-bind:class="{ 'is-selected': locationType === @js($locationCase->value) }"
                                    x-on:click="locationType = @js($locationCase->value); typeof $root.appointmentDraftQueueSave === 'function' && $root.appointmentDraftQueueSave($wire)"
                                    role="radio"
                                    x-bind:aria-checked="locationType === @js($locationCase->value) ? 'true' : 'false'"
                                >{{ $locationCase->label() }}</button>
                            @endforeach
                        </div>
                        @error('newLocationType')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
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
                        x-data="{ apptType: @entangle('newType').live }"
                    >
                        @foreach (\App\Domains\Appointments\Enums\AppointmentType::cases() as $typeCase)
                            <button
                                type="button"
                                class="tm-choice-btn"
                                x-bind:class="{ 'is-selected': apptType === @js($typeCase->value) }"
                                x-on:click="apptType = @js($typeCase->value); typeof $root.appointmentDraftQueueSave === 'function' && $root.appointmentDraftQueueSave($wire)"
                                role="radio"
                                x-bind:aria-checked="apptType === @js($typeCase->value) ? 'true' : 'false'"
                            >{{ $typeCase->label() }}</button>
                        @endforeach
                    </div>
                    @error('newType')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="tm-divider"></div>

            <div class="tm-section" style="padding-bottom:0.25rem;">
                <p class="tm-section__title">Notes</p>
                <div class="tm-field tm-field--full">
                    <label for="appt-notes" class="tm-label">Pre-session notes</label>
                    <textarea
                        id="appt-notes"
                        wire:model.blur="newNotes"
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

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="saveAppointmentSubmitting"
                x-on:click="if (!saveAppointmentSubmitting) appointmentDraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="saveAppointmentSubmitting">
                @if ($isEditing)
                    <x-loading.busy-button alpine-busy="saveAppointmentSubmitting" idle-label="Save changes" busy-label="Saving…" />
                @else
                    <x-loading.busy-button alpine-busy="saveAppointmentSubmitting" idle-label="Save appointment" busy-label="Saving…" />
                @endif
            </button>
        </div>
    </form>
</x-form-modal>
