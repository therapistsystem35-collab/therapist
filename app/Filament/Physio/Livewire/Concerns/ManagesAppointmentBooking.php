<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Actions\ResolveAppointmentPatientSelectionAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\ResolveAppointmentPatientSelectionData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\AppointmentNotEditableException;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Booking\Services\BookingCapacityProbeService;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Slide-over booking state, client draft synchronization, patient typeahead,
 * and create/update mutations for appointments.
 *
 * Owned exclusively by {@see \App\Filament\Physio\Livewire\AppointmentBookingModal}.
 * Location defaults / clinic gate: {@see ResolvesAppointmentBookingLocations}.
 * Clock math: {@see AppointmentBookingComposer}.
 */
trait ManagesAppointmentBooking
{
    use ResolvesAppointmentBookingLocations;

    // ─── Slide-over state ─────────────────────────────────────────────────────
    public bool $showSlideover = false;

    /**
     * Set when saving would take a place that online booking counts on (spec 10.12). The modal then
     * asks "Save anyway". Never a hard block.
     *
     * @var array{capacity: int, appointments: int, holds: int, peak: int}|null
     */
    public ?array $capacityWarning = null;

    /** True for the one save that follows "Save anyway". */
    protected bool $capacityConfirmed = false;

    public string $newPatient = '';

    public int $selectedPatientId = 0;

    /** @var string Display name locked in when a dropdown result is chosen. */
    public string $selectedPatientLabel = '';

    public string $newDate = '2026-05-26';

    public string $newTime = '09:00';

    public string $newTimeHour = '9';

    public string $newTimeMinute = '00';

    public string $newTimePeriod = 'AM';

    public string $newDuration = '45';

    public string $newType = 'followup';

    public string $newLocationType = 'clinic';

    public string $newTherapistLocationId = '';

    public string $newNotes = '';

    /**
     * Live-search results for the patient typeahead in the slide-over.
     * Populated by updatedNewPatient(); cleared on selection or close.
     *
     * @var array<int, array{id:int, name:string, phone:string|null}>
     */
    public array $patientSearchResults = [];

    /**
     * Preloaded therapist patients for the create-appointment typeahead.
     * Loaded on focus; Alpine filters client-side as the therapist types.
     *
     * @var array<int, array{id: int, name: string, phone: ?string}>
     */
    public array $patientPickerOptions = [];

    // Edit-mode flags — server-controlled only; client JS must NOT mutate them.
    #[Locked]
    public bool $isEditing = false;

    #[Locked]
    public string $editingApptId = '';

    #[Locked]
    public int $editingInjuryId = 0;

    // Display-only patient name in edit mode — read-only label, no security surface.
    public string $editingPatientName = '';

    // ─── Helpers & Options ───────────────────────────────────────────────────

    /**
     * Display labels for the type selector in the slide-over.
     */
    public function getAppointmentTypes(): array
    {
        return array_map(
            static fn (AppointmentType $t): string => $t->label(),
            AppointmentType::cases(),
        );
    }

    public function getDurationOptions(): array
    {
        return AppointmentBookingComposer::durationPresetValues();
    }

    public function getDurationMin(): int
    {
        return AppointmentFieldGuard::DURATION_MIN;
    }

    public function getDurationMax(): int
    {
        return AppointmentFieldGuard::DURATION_MAX;
    }

    /**
     * Hour options (1–12) for the appointment time picker.
     *
     * @return list<string>
     */
    public function getTimeHourOptions(): array
    {
        return AppointmentBookingComposer::timeHourOptions();
    }

    /**
     * Minute options (00–59) for the appointment time picker.
     *
     * @return list<string>
     */
    public function getTimeMinuteOptions(): array
    {
        return AppointmentBookingComposer::timeMinuteOptions();
    }

    /**
     * @return list<string>
     */
    public function getTimePeriodOptions(): array
    {
        return AppointmentBookingComposer::timePeriodOptions();
    }

    protected function bookingTherapistId(): int
    {
        return (int) auth()->id();
    }

    protected function bookingAppointmentRepository(): AppointmentRepository
    {
        return $this->repository;
    }

    /**
     * Full patient display name including optional middle name.
     *
     * @param  object{first_name?:string|null,middle_name?:string|null,last_name?:string|null}|null  $user
     */
    protected function bookingPatientUserDisplayName(?object $user): string
    {
        if ($user === null) {
            return '';
        }

        return trim(collect([
            $user->first_name ?? null,
            $user->middle_name ?? null,
            $user->last_name ?? null,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
    }

    protected function bookingAppointmentPatientDisplayName(AppointmentSchedule $appt): string
    {
        if (filled($appt->guest_patient_name)) {
            return trim((string) $appt->guest_patient_name);
        }

        return $this->bookingPatientUserDisplayName($appt->patient?->user);
    }

    protected function normalizeNewTimeFields(): void
    {
        $fields = AppointmentBookingComposer::normalizeAmPmFields(
            $this->newTimeHour,
            $this->newTimeMinute,
            $this->newTimePeriod,
        );

        $this->newTimeHour = $fields['hour'];
        $this->newTimeMinute = $fields['minute'];
        $this->newTimePeriod = $fields['period'];
    }

    protected function syncNewTimeFromFields(): void
    {
        $this->normalizeNewTimeFields();
        $this->newTime = AppointmentBookingComposer::composeTime24(
            $this->newTimeHour,
            $this->newTimeMinute,
            $this->newTimePeriod,
        );
    }

    public function setAppointmentTimePeriod(string $period): void
    {
        $this->newTimePeriod = AppointmentBookingComposer::normalizePeriod($period);
        $this->syncNewTimeFromFields();
    }

    protected function populateNewTimeFields(string $time24): void
    {
        $fields = AppointmentBookingComposer::fieldsFromTime24($time24);

        $this->newTimeHour = $fields['hour'];
        $this->newTimeMinute = $fields['minute'];
        $this->newTimePeriod = $fields['period'];
        $this->newTime = $fields['time24'];
    }

    public function updatedNewTimeHour(): void
    {
        $this->syncNewTimeFromFields();
    }

    public function updatedNewTimeMinute(): void
    {
        $this->syncNewTimeFromFields();
    }

    public function updatedNewTimePeriod(): void
    {
        $this->syncNewTimeFromFields();
    }

    public function updatedNewTime(): void
    {
        $this->populateNewTimeFields($this->newTime);
    }

    // ─── Patient Picker & Typeahead ──────────────────────────────────────────

    /**
     * Load (once) this therapist's patients for the appointment picker.
     *
     * @return list<array{id: int, name: string, phone: ?string, reminders_enabled: bool}>
     */
    public function openPatientPicker(): array
    {
        if ($this->patientPickerOptions !== []) {
            return $this->patientPickerOptions;
        }

        $results = app(PhysioPatientListRepository::class)
            ->listOwnedForPicker(
                therapistUserId: $this->bookingTherapistId(),
                limit: 150,
            );

        $this->patientPickerOptions = $results
            ->map(function ($p): array {
                $rawPhone = $p->user?->phone !== null && $p->user->phone !== ''
                    ? (string) $p->user->phone
                    : null;

                return [
                    'id' => (int) $p->id,
                    'name' => $this->bookingPatientUserDisplayName($p->user),
                    'phone' => $rawPhone,
                    'phone_display' => $rawPhone !== null
                        ? app(PhoneDisplayFormatter::class)->format($rawPhone)
                        : null,
                    'reminders_enabled' => (bool) $p->appointment_reminders_enabled,
                ];
            })
            ->values()
            ->all();

        $this->patientSearchResults = $this->patientPickerOptions;

        return $this->patientPickerOptions;
    }

    public function updatedNewPatient(): void
    {
        if (blank($this->newPatient)) {
            $this->selectedPatientId = 0;
            $this->selectedPatientLabel = '';

            return;
        }

        if ($this->selectedPatientId > 0 && trim($this->newPatient) !== $this->selectedPatientLabel) {
            $this->selectedPatientId = 0;
            $this->selectedPatientLabel = '';
        }
    }

    public function selectPatient(int $patientId, string $patientName): void
    {
        $this->selectedPatientId = $patientId;
        $this->selectedPatientLabel = $patientName;
        $this->newPatient = $patientName;
        $this->patientSearchResults = [];
    }

    public function useWalkInPatientName(): void
    {
        $this->selectedPatientId = 0;
        $this->selectedPatientLabel = '';
        $this->patientSearchResults = [];
    }

    // ─── Slide-over Lifecycle Actions ────────────────────────────────────────

    public function openSlideover(): void
    {
        $this->reset(
            'newPatient',
            'selectedPatientId',
            'selectedPatientLabel',
            'newNotes',
            'editingPatientName',
            'patientSearchResults',
            'patientPickerOptions',
        );

        $this->isEditing = false;
        $this->editingApptId = '';
        $this->editingInjuryId = 0;

        $this->newDate = Carbon::now()->format('Y-m-d');

        $this->populateNewTimeFields('09:00');
        $this->newDuration = '45';
        $this->newType = AppointmentType::FollowUp->value;
        $this->newLocationType = AppointmentLocationType::Clinic->value;
        $this->newTherapistLocationId = $this->defaultTherapistLocationId();
        $this->showSlideover = true;
    }

    public function openSlideoverForDate(string $date): void
    {
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $date);
        } catch (Throwable) {
            return;
        }

        if ($parsed === false) {
            return;
        }

        $this->reset(
            'newPatient',
            'selectedPatientId',
            'selectedPatientLabel',
            'newNotes',
            'editingPatientName',
            'patientSearchResults',
            'patientPickerOptions',
        );

        $this->isEditing = false;
        $this->editingApptId = '';
        $this->editingInjuryId = 0;

        $this->newDate = $parsed->format('Y-m-d');
        $this->populateNewTimeFields('09:00');
        $this->newDuration = '45';
        $this->newType = AppointmentType::FollowUp->value;
        $this->newLocationType = AppointmentLocationType::Clinic->value;
        $this->newTherapistLocationId = $this->defaultTherapistLocationId();
        $this->showSlideover = true;
    }

    public function openEdit(string $encryptedId): void
    {
        $this->patientSearchResults = [];
        $this->patientPickerOptions = [];

        try {
            $apptId = EncryptedId::decode($encryptedId);
        } catch (Throwable) {
            $this->notifyError('Appointment not found.');

            return;
        }

        $appt = $this->bookingAppointmentRepository()->findForTherapist($apptId, $this->bookingTherapistId());

        if ($appt === null) {
            $this->notifyError('Appointment not found.');

            return;
        }

        $appt->loadMissing('patient.user:id,first_name,middle_name,last_name');

        $this->newDate = $appt->date->format('Y-m-d');
        $this->populateNewTimeFields(substr((string) $appt->time, 0, 5));
        $this->newDuration = (string) $appt->duration;
        $this->newType = $appt->type->value;
        $this->newLocationType = $appt->location_type->value;
        $this->newTherapistLocationId = $appt->therapist_location_id !== null
            ? (string) $appt->therapist_location_id
            : ($appt->location_type === AppointmentLocationType::Clinic ? $this->defaultTherapistLocationId() : '');
        $this->newNotes = (string) ($appt->notes ?? '');

        $this->editingPatientName = $this->bookingAppointmentPatientDisplayName($appt);
        $this->editingInjuryId = (int) ($appt->injury_id ?? 0);
        $this->newPatient = $this->editingPatientName;

        if ($appt->patient_id !== null) {
            $this->selectedPatientId = (int) $appt->patient_id;
            $this->selectedPatientLabel = $this->editingPatientName;
        } else {
            $this->selectedPatientId = 0;
            $this->selectedPatientLabel = '';
        }

        $this->isEditing = true;
        $this->editingApptId = $encryptedId;

        $this->showSlideover = true;
    }

    public function closeSlideover(): void
    {
        $this->showSlideover = false;
        $this->isEditing = false;
        $this->editingApptId = '';
        $this->editingInjuryId = 0;
        $this->editingPatientName = '';
        $this->newPatient = '';
        $this->selectedPatientId = 0;
        $this->selectedPatientLabel = '';
        $this->patientSearchResults = [];
        $this->patientPickerOptions = [];
    }

    public function resetAppointmentForm(): void
    {
        $this->capacityWarning = null;
        $this->resetValidation();
        $this->closeSlideover();
    }

    /**
     * @param  array<string, mixed>  $clientData
     */
    public function saveAppointmentFromClient(array $clientData): void
    {
        $this->isEditing = false;
        $this->editingApptId = '';
        $this->editingInjuryId = 0;
        $this->applyClientAppointmentDraft($clientData);
        $this->capacityWarning = null;
        $this->saveAppointment();
    }

    /**
     * @param  array<string, mixed>  $clientData
     */
    public function submitEditAppointmentFromClient(string $encryptedId, array $clientData): void
    {
        if ($encryptedId === '') {
            return;
        }

        $this->isEditing = true;
        $this->editingApptId = $encryptedId;
        $this->applyClientAppointmentDraft($clientData);
        $this->capacityWarning = null;
        $this->saveAppointment();
    }

    /**
     * "Save anyway" after the capacity warning. The draft is still in the component's properties.
     */
    public function saveAppointmentAnyway(): void
    {
        $this->capacityWarning = null;
        $this->capacityConfirmed = true;

        try {
            $this->saveAppointment();
        } finally {
            $this->capacityConfirmed = false;
        }
    }

    public function dismissCapacityWarning(): void
    {
        $this->capacityWarning = null;
    }

    /**
     * Spec 10.12: probe capacity and pending holds before saving. Returns true when the save
     * should stop for the warning.
     */
    protected function stopForCapacityWarning(?int $excludeAppointmentId): bool
    {
        if ($this->capacityConfirmed || AppointmentLocationType::tryFrom($this->newLocationType) !== AppointmentLocationType::Clinic) {
            return false;
        }

        $this->capacityWarning = app(BookingCapacityProbeService::class)->probe(
            $this->bookingTherapistId(),
            $this->newTherapistLocationId !== '' ? (int) $this->newTherapistLocationId : null,
            $this->newDate,
            $this->newTime,
            (int) $this->newDuration,
            $excludeAppointmentId,
        );

        return $this->capacityWarning !== null;
    }

    /**
     * @param  array<string, mixed>  $clientData
     */
    protected function applyClientAppointmentDraft(array $clientData): void
    {
        $this->newDate = trim((string) ($clientData['newDate'] ?? ''));
        $this->newTimeHour = (string) ($clientData['newTimeHour'] ?? '');
        $this->newTimeMinute = (string) ($clientData['newTimeMinute'] ?? '');
        $this->newTimePeriod = AppointmentBookingComposer::normalizePeriod(
            (string) ($clientData['newTimePeriod'] ?? 'AM'),
        );
        $this->newDuration = (string) ($clientData['newDuration'] ?? '');
        $this->newType = (string) ($clientData['newType'] ?? '');
        $this->newLocationType = (string) ($clientData['newLocationType'] ?? '');
        $this->newTherapistLocationId = (string) ($clientData['newTherapistLocationId'] ?? '');
        $this->newNotes = (string) ($clientData['newNotes'] ?? '');
        $this->newPatient = trim((string) ($clientData['newPatient'] ?? ''));
        $this->selectedPatientId = (int) ($clientData['selectedPatientId'] ?? 0);
        $this->selectedPatientLabel = (string) ($clientData['selectedPatientLabel'] ?? '');

        $originalPatientId = (int) ($clientData['originalPatientId'] ?? 0);
        $injuryId = (int) ($clientData['injuryId'] ?? $this->editingInjuryId);

        if ($this->isEditing && $this->selectedPatientId !== $originalPatientId) {
            $this->editingInjuryId = 0;
        } else {
            $this->editingInjuryId = $injuryId;
        }
    }

    /**
     * @return array{patientId: ?int, guestPatientName: ?string, autoLinkedFromTypedName: bool}|null
     */
    protected function resolvePatientSelection(): ?array
    {
        $resolved = app(ResolveAppointmentPatientSelectionAction::class)->execute(
            new ResolveAppointmentPatientSelectionData(
                therapistId: $this->bookingTherapistId(),
                selectedPatientId: $this->selectedPatientId,
                typedGuestName: $this->newPatient,
            ),
        );

        if ($resolved->patientNotFound) {
            $this->notifyError('Patient not found.');

            return null;
        }

        return [
            'patientId' => $resolved->patientId,
            'guestPatientName' => $resolved->guestPatientName,
            'autoLinkedFromTypedName' => $resolved->autoLinkedFromTypedName,
        ];
    }

    public function saveAppointment(): void
    {
        $this->syncNewTimeFromFields();
        $this->newPatient = trim($this->newPatient);

        // Recompute the clinic location deterministically from the current
        // toggle + the therapist's actual locations, rather than trusting
        // whatever the client last synced — a 1-location therapist never
        // sees a dropdown, so this is the only place that value is set.
        $this->newTherapistLocationId = AppointmentBookingComposer::resolveLocationIdForSave(
            $this->newLocationType,
            $this->newTherapistLocationId,
            $this->therapistLocations,
        );

        $durationMin = $this->getDurationMin();
        $durationMax = $this->getDurationMax();

        // Validation rules: patient is required on both create and edit.
        $rules = [
            'newDate' => ['required', 'date_format:Y-m-d'],
            'newTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
            'newTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
            'newTimePeriod' => ['required', 'in:AM,PM'],
            'newTime' => ['required', 'date_format:H:i'],
            'newDuration' => ['required', 'numeric', "min:{$durationMin}", "max:{$durationMax}"],
            'newType' => ['required', 'in:'.implode(',', AppointmentType::values())],
            'newLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
            'newTherapistLocationId' => array_values(array_filter([
                $this->requiresClinicLocationSelection() ? 'required_if:newLocationType,clinic' : null,
                'nullable',
                Rule::exists('therapist_locations', 'id')->whereNull('deleted_at'),
            ])),
            'newNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ];

        $messages = [];

        if ($this->requiresClinicLocationSelection()) {
            $messages['newTherapistLocationId.required_if'] = 'Add a clinic location in Settings > Appointment before booking a clinic appointment.';
        }

        if ($this->selectedPatientId > 0) {
            $rules['selectedPatientId'] = ['required', 'integer', 'min:1'];
        } else {
            $rules['newPatient'] = [
                'required',
                'string',
                'min:2',
                'max:'.AppointmentFieldGuard::GUEST_NAME_MAX,
            ];
        }

        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $e) {
            $this->notifyError($e->validator->errors()->first() ?? 'Please check the form and try again.');
            throw $e;
        }

        try {
            $patientSelection = $this->resolvePatientSelection();

            if ($patientSelection === null) {
                return;
            }

            if ($patientSelection['autoLinkedFromTypedName']) {
                $this->notifySuccess(
                    'Matched an existing patient profile for “'.trim($this->newPatient).'” and linked this appointment to it.',
                );
            }

            if ($this->isEditing) {
                $apptId = EncryptedId::decode($this->editingApptId);

                $existing = $this->bookingAppointmentRepository()->findForTherapist($apptId, $this->bookingTherapistId());

                if ($existing === null) {
                    $this->notifyError('Appointment not found.');

                    return;
                }

                $this->authorize('update', $existing);

                if ($this->stopForCapacityWarning($apptId)) {
                    return;
                }

                $data = new UpdateAppointmentData(
                    appointmentId: $apptId,
                    date: $this->newDate,
                    time: $this->newTime.':00',
                    duration: (int) $this->newDuration,
                    type: AppointmentType::from($this->newType),
                    injuryId: $this->editingInjuryId > 0 ? $this->editingInjuryId : null,
                    notes: blank($this->newNotes) ? null : trim($this->newNotes),
                    locationType: AppointmentLocationType::from($this->newLocationType),
                    therapistLocationId: $this->newTherapistLocationId !== '' ? (int) $this->newTherapistLocationId : null,
                    updatePatient: true,
                    patientId: $patientSelection['patientId'],
                    guestPatientName: $patientSelection['guestPatientName'],
                );

                app(AppointmentService::class)->update($data, $this->bookingTherapistId());

                $this->resetAppointmentForm();
                $this->afterAppointmentBookingMutation();

                $this->notifySuccess('Appointment updated.');
                $this->dispatch('close-appointment-modal');

                return;
            }

            $this->authorize('create', AppointmentSchedule::class);

            if ($this->stopForCapacityWarning(null)) {
                return;
            }

            $data = new CreateAppointmentData(
                therapistId: $this->bookingTherapistId(),
                patientId: $patientSelection['patientId'],
                guestPatientName: $patientSelection['guestPatientName'],
                date: $this->newDate,
                time: $this->newTime.':00',
                duration: (int) $this->newDuration,
                type: AppointmentType::from($this->newType),
                injuryId: null,
                notes: blank($this->newNotes) ? null : trim($this->newNotes),
                locationType: AppointmentLocationType::from($this->newLocationType),
                therapistLocationId: $this->newTherapistLocationId !== '' ? (int) $this->newTherapistLocationId : null,
            );

            $appointment = app(CreateAppointmentAction::class)->execute($data);

            $this->resetAppointmentForm();
            $this->afterAppointmentBookingMutation();

            $this->notifySuccess(
                'Appointment saved. '.TherapistTimezone::caption($appointment),
            );
            $this->dispatch('close-appointment-modal');
        } catch (ValidationException $e) {
            $this->notifyError($e->validator->errors()->first() ?? 'Please check the form and try again.');
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (AppointmentNotEditableException) {
            $this->notifyError('Cannot edit a closed appointment.');
        } catch (InvalidStatusTransitionException $e) {
            $this->notifyError($e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->notifyError($e->getMessage());
        }
    }

    protected function afterAppointmentBookingMutation(): void
    {
        GetTherapistAppointmentStatsAction::forgetCache($this->bookingTherapistId());
        $this->dispatch('appointments-updated');
        $this->dispatch('appointment-saved');
    }
}
