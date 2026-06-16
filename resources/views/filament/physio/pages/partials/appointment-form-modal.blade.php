<x-form-modal
    :title="$isEditing ? 'Edit appointment' : 'New appointment'"
    :subtitle="$isEditing ? 'Update schedule and session details.' : 'Book a session for one of your patients.'"
    alpine-show="appointmentModalOpen"
    wire-reset-method="resetAppointmentForm"
    lock-when="saveAppointmentSubmitting"
    dialog-id="appointment-form"
>
    <form
        x-on:submit.prevent="
            if (saveAppointmentSubmitting) return;
            if (! $el.reportValidity()) return;
            saveAppointmentSubmitting = true;
            $wire.saveAppointment().finally(() => { saveAppointmentSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="saveAppointmentSubmitting">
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
                        x-data="{ open: false }"
                        x-on:keydown.escape.window="open = false"
                    >
                        <label for="appt-patient" class="tm-label">
                            Patient <span class="tm-required">*</span>
                        </label>
                        <div style="position:relative;">
                            <input
                                id="appt-patient"
                                type="text"
                                placeholder="Type a name — no profile required…"
                                wire:model.live.debounce.300ms="newPatient"
                                x-on:focus="open = true"
                                x-on:keydown.tab="open = false"
                                x-on:blur="setTimeout(() => open = false, 150)"
                                autocomplete="off"
                                required
                                minlength="2"
                                maxlength="150"
                                class="tm-input @error('newPatient') is-invalid @enderror"
                                style="@if(strlen($newPatient) >= 2 && $selectedPatientId > 0) border-color:#1d9e75;background:#f0fdf4; @endif"
                            >

                            @if (strlen($newPatient) >= 2)
                                <div
                                    x-show="open"
                                    x-cloak
                                    style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                                           background:#ffffff;border:1px solid #e5e7eb;
                                           border-radius:8px;
                                           box-shadow:0 4px 16px rgba(0,0,0,0.08);
                                           z-index:200;max-height:240px;overflow-y:auto;"
                                >
                                    <div
                                        wire:click="useWalkInPatientName"
                                        x-on:click="open = false"
                                        style="padding:10px 14px;cursor:pointer;border-bottom:1px solid #e5e7eb;
                                               background:#f0fdf4;font-size:12px;font-weight:600;color:#166534;"
                                        onmouseover="this.style.background='#dcfce7'"
                                        onmouseout="this.style.background='#f0fdf4'"
                                    >
                                        Use "{{ $newPatient }}" as walk-in (no profile)
                                    </div>

                                    @if (count($patientSearchResults) > 0)
                                        <div style="padding:6px 14px 4px;font-size:10px;font-weight:600;
                                                    letter-spacing:0.04em;text-transform:uppercase;color:#9ca3af;">
                                            Or link an existing profile
                                        </div>
                                        @foreach ($patientSearchResults as $result)
                                            <div
                                                wire:click="selectPatient({{ $result['id'] }}, '{{ addslashes($result['name']) }}')"
                                                x-on:click="open = false"
                                                style="padding:10px 14px;cursor:pointer;border-bottom:1px solid #f3f4f6;"
                                                onmouseover="this.style.background='#f9fafb'"
                                                onmouseout="this.style.background='#ffffff'"
                                            >
                                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                                    {{ $result['name'] }}
                                                </div>
                                                @if (! empty($result['phone']))
                                                    <div style="font-size:11px;color:#6b7280;margin-top:2px;">
                                                        {{ $result['phone'] }}
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            @endif
                        </div>
                        <p class="tm-hint" style="margin:0.35rem 0 0;font-size:0.75rem;">
                            @if ($selectedPatientId > 0)
                                Linked to an existing profile — keep typing to switch to a walk-in name.
                            @else
                                Tab to the next field to keep "{{ strlen($newPatient) >= 2 ? $newPatient : 'your name' }}" as a walk-in, or pick a profile from the list.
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
                            >
                                <button
                                    type="button"
                                    class="tm-choice-btn {{ $newTimePeriod === 'AM' ? 'is-selected' : '' }}"
                                    wire:click="setAppointmentTimePeriod('AM')"
                                    style="min-height:40px;padding:0.35rem 0.5rem;font-size:0.8125rem;"
                                >AM</button>
                                <button
                                    type="button"
                                    class="tm-choice-btn {{ $newTimePeriod === 'PM' ? 'is-selected' : '' }}"
                                    wire:click="setAppointmentTimePeriod('PM')"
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

                    <div class="tm-field tm-field--full">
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
                                class="tm-choice-btn {{ $newType === $typeCase->value ? 'is-selected' : '' }}"
                                wire:click="$set('newType', '{{ $typeCase->value }}')"
                                role="radio"
                                aria-checked="{{ $newType === $typeCase->value ? 'true' : 'false' }}"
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
                x-on:click="if (!saveAppointmentSubmitting) { appointmentModalOpen = false; $wire.resetAppointmentForm(); }"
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
