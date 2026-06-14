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
                    <div class="tm-field tm-field--full" x-data="{ open: false, confirmed: false }">
                        <label for="appt-patient" class="tm-label">
                            Patient <span class="tm-required">*</span>
                        </label>
                        <div style="position:relative;">
                            <input
                                id="appt-patient"
                                type="text"
                                placeholder="Type name to search…"
                                wire:model.live.debounce.300ms="newPatient"
                                x-on:focus="open = true"
                                x-on:click.outside="open = false"
                                autocomplete="off"
                                class="tm-input @error('selectedPatientId') is-invalid @enderror"
                                :style="confirmed ? 'border-color:#1d9e75;background:#f0fdf4;' : ''"
                            >

                            @if (count($patientSearchResults) > 0)
                                <div
                                    x-show="open"
                                    x-cloak
                                    style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                                           background:#ffffff;border:1px solid #e5e7eb;
                                           border-radius:8px;
                                           box-shadow:0 4px 16px rgba(0,0,0,0.08);
                                           z-index:200;max-height:200px;overflow-y:auto;"
                                >
                                    @foreach ($patientSearchResults as $result)
                                        <div
                                            wire:click="selectPatient({{ $result['id'] }}, '{{ addslashes($result['name']) }}')"
                                            x-on:click="open = false; confirmed = true"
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
                                </div>
                            @endif

                            @if (strlen($newPatient) >= 2 && count($patientSearchResults) === 0)
                                <div
                                    x-show="open"
                                    x-cloak
                                    style="position:absolute;top:calc(100% + 4px);left:0;right:0;
                                           background:#ffffff;border:1px solid #e5e7eb;
                                           border-radius:8px;padding:12px 14px;
                                           font-size:12px;color:#9ca3af;z-index:200;"
                                >
                                    No patients found for "{{ $newPatient }}".
                                </div>
                            @endif
                        </div>
                        @error('selectedPatientId')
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
                        <label for="appt-time" class="tm-label">
                            Time <span class="tm-required">*</span>
                        </label>
                        <input
                            id="appt-time"
                            type="time"
                            wire:model.blur="newTime"
                            step="900"
                            required
                            class="tm-input @error('newTime') is-invalid @enderror"
                        >
                        @error('newTime')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="appt-dur" class="tm-label">
                            Duration <span class="tm-required">*</span>
                        </label>
                        <select
                            id="appt-dur"
                            wire:model.blur="newDuration"
                            required
                            class="tm-input @error('newDuration') is-invalid @enderror"
                        >
                            @foreach ($this->getDurationOptions() as $d)
                                <option value="{{ $d }}">{{ $d }} min</option>
                            @endforeach
                        </select>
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
