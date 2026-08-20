@php
    $patient = $this->patient;
@endphp

<x-form-modal
    title="New appointment"
    subtitle="Schedule a session for this patient."
    alpine-show="bookingModalOpen"
    alpine-close-method="bookingDraftAccidentalClose($wire)"
    lock-when="bookingSubmitting"
    dialog-id="patient-booking-appointment"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (bookingSubmitting) return;
            if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
                window.theralinkSyncFormFieldsToWire($wire, $el, {
                    '#booking-date': 'bookingDate',
                    '#booking-time-hour': 'bookingTimeHour',
                    '#booking-time-minute': 'bookingTimeMinute',
                    '#booking-dur': 'bookingDuration',
                    '#booking-notes': 'bookingNotes',
                });
            }
            if (! $el.reportValidity()) return;
            bookingSubmitting = true;
            $wire.saveBooking().finally(() => { bookingSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="booking" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="bookingSubmitting"
            x-on:input.debounce.400ms="bookingDraftQueueSave($wire)"
            x-on:change="bookingDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Patient</p>
                <div class="tm-field tm-field--full">
                    <div class="tm-prefill-card">
                        <div class="tm-prefill-card__avatar" aria-hidden="true">
                            {{ strtoupper(substr($patient->user->first_name ?? '', 0, 1)) }}{{ strtoupper(substr($patient->user->last_name ?? '', 0, 1)) }}
                        </div>
                        <div class="tm-prefill-card__body">
                            <div class="tm-prefill-card__name">
                                {{ $patient->user->first_name }} {{ $patient->user->last_name }}
                            </div>
                            <div class="tm-prefill-card__meta">{{ $patient->file_no }}</div>
                        </div>
                    </div>
                    <p class="tm-hint" style="margin:0.35rem 0 0;font-size:0.75rem;">
                        Patient is pre-filled for this visit.
                    </p>
                </div>
            </div>

            <div class="tm-divider"></div>

            <div class="tm-section">
                <p class="tm-section__title">Schedule</p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="booking-date" class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="booking-date"
                            type="date"
                            wire:model.blur="bookingDate"
                            required
                            class="tm-input @error('bookingDate') is-invalid @enderror"
                        >
                        @error('bookingDate')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label">
                            Time <span class="tm-required">*</span>
                        </span>
                        <div class="tm-time-row">
                            <input
                                id="booking-time-hour"
                                type="text"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="9"
                                wire:model.blur="bookingTimeHour"
                                required
                                pattern="[0-9]{1,2}"
                                aria-label="Hour"
                                class="tm-input @error('bookingTimeHour') is-invalid @enderror @error('bookingTime') is-invalid @enderror"
                            >
                            <span class="tm-time-row__sep" aria-hidden="true">:</span>
                            <input
                                id="booking-time-minute"
                                type="text"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="00"
                                wire:model.blur="bookingTimeMinute"
                                required
                                pattern="[0-9]{1,2}"
                                aria-label="Minute"
                                class="tm-input @error('bookingTimeMinute') is-invalid @enderror @error('bookingTime') is-invalid @enderror"
                            >
                            <div
                                class="tm-type-grid"
                                role="group"
                                aria-label="AM or PM"
                                x-data="{ period: @entangle('bookingTimePeriod').live }"
                            >
                                <button
                                    type="button"
                                    class="tm-choice-btn"
                                    x-bind:class="{ 'is-selected': period === 'AM' }"
                                    x-on:click="period = 'AM'; typeof $root.bookingDraftQueueSave === 'function' && $root.bookingDraftQueueSave($wire)"
                                >AM</button>
                                <button
                                    type="button"
                                    class="tm-choice-btn"
                                    x-bind:class="{ 'is-selected': period === 'PM' }"
                                    x-on:click="period = 'PM'; typeof $root.bookingDraftQueueSave === 'function' && $root.bookingDraftQueueSave($wire)"
                                >PM</button>
                            </div>
                        </div>
                        @error('bookingTimeHour')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('bookingTimeMinute')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('bookingTimePeriod')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('bookingTime')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="booking-dur" class="tm-label">
                            Duration <span class="tm-required">*</span>
                        </label>
                        <select
                            id="booking-dur"
                            wire:model.blur="bookingDuration"
                            required
                            class="tm-input @error('bookingDuration') is-invalid @enderror"
                        >
                            @foreach ($this->getBookingDurations() as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('bookingDuration')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label">
                            Location <span class="tm-required">*</span>
                        </span>
                        <div
                            class="tm-type-grid appt-loc-toggle @error('bookingLocationType') is-invalid @enderror"
                            role="radiogroup"
                            aria-label="Appointment location"
                            x-data="{ locationType: @entangle('bookingLocationType').live }"
                        >
                            @foreach (\App\Domains\Appointments\Enums\AppointmentLocationType::cases() as $locationCase)
                                <button
                                    type="button"
                                    class="tm-choice-btn appt-loc-toggle__btn appt-loc-toggle__btn--{{ $locationCase->value }}"
                                    x-bind:class="{ 'is-selected': locationType === @js($locationCase->value) }"
                                    x-on:click="locationType = @js($locationCase->value); typeof $root.bookingDraftQueueSave === 'function' && $root.bookingDraftQueueSave($wire)"
                                    role="radio"
                                    x-bind:aria-checked="locationType === @js($locationCase->value) ? 'true' : 'false'"
                                >{{ $locationCase->label() }}</button>
                            @endforeach
                        </div>
                        @error('bookingLocationType')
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
                        class="tm-type-grid tm-type-grid--quad @error('bookingType') is-invalid @enderror"
                        role="radiogroup"
                        aria-label="Appointment type"
                        x-data="{ apptType: @entangle('bookingType').live }"
                    >
                        @foreach (\App\Domains\Appointments\Enums\AppointmentType::cases() as $type)
                            <button
                                type="button"
                                class="tm-choice-btn"
                                x-bind:class="{ 'is-selected': apptType === @js($type->value) }"
                                x-on:click="apptType = @js($type->value); typeof $root.bookingDraftQueueSave === 'function' && $root.bookingDraftQueueSave($wire)"
                                role="radio"
                                x-bind:aria-checked="apptType === @js($type->value) ? 'true' : 'false'"
                            >{{ $type->label() }}</button>
                        @endforeach
                    </div>
                    @error('bookingType')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="tm-divider"></div>

            <div class="tm-section" style="padding-bottom:0.25rem;">
                <p class="tm-section__title">Notes</p>
                <div class="tm-field tm-field--full">
                    <label for="booking-notes" class="tm-label">Pre-session notes</label>
                    <textarea
                        id="booking-notes"
                        wire:model.blur="bookingNotes"
                        rows="2"
                        maxlength="5000"
                        placeholder="Pre-session notes or reminders…"
                        class="tm-input tm-input--textarea @error('bookingNotes') is-invalid @enderror"
                    ></textarea>
                    @error('bookingNotes')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="bookingSubmitting"
                x-on:click="if (!bookingSubmitting) bookingDraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="bookingSubmitting">
                <x-loading.busy-button alpine-busy="bookingSubmitting" idle-label="Save appointment" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
