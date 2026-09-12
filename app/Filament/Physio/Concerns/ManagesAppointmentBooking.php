<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Actions\RescheduleAppointmentAction;
use App\Domains\Appointments\Actions\ResolveAppointmentPatientSelectionAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\ResolveAppointmentPatientSelectionData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\AppointmentNotEditableException;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Therapists\Interface\Services\ITherapistLocationService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Slide-over booking state, client draft synchronization, patient typeahead,
 * and create/update mutations for appointments.
 */
trait ManagesAppointmentBooking
{
    // ─── Slide-over state ─────────────────────────────────────────────────────
    public bool $showSlideover = false;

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

    public function requiresClinicLocationSelection(): bool
    {
        $userId = auth()->id();

        if ($userId === null) {
            return false;
        }

        if (isset($this->featureAccessService)) {
            return $this->featureAccessService->hasAutomation((int) $userId);
        }

        return app(IFeatureAccessService::class)->hasAutomation((int) $userId);
    }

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
        return ['30', '45', '60', '90'];
    }

    /**
     * The authenticated therapist's clinic locations, scoped through
     * therapistProfile.locations — never all therapist_locations rows.
     */
    #[Computed]
    public function therapistLocations(): Collection
    {
        return app(ITherapistLocationService::class)
            ->locationsForTherapistUser(auth()->user())
            ->sortByDesc('is_default')
            ->values();
    }

    public function defaultTherapistLocationId(): string
    {
        $locations = $this->therapistLocations;
        $default = $locations->firstWhere('is_default', true) ?? $locations->first();

        return $default !== null ? (string) $default->id : '';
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
        return array_map(
            static fn (int $hour): string => (string) $hour,
            range(1, 12),
        );
    }

    /**
     * Minute options (00–59) for the appointment time picker.
     *
     * @return list<string>
     */
    public function getTimeMinuteOptions(): array
    {
        return array_map(
            static fn (int $minute): string => str_pad((string) $minute, 2, '0', STR_PAD_LEFT),
            range(0, 59),
        );
    }

    /**
     * @return list<string>
     */
    public function getTimePeriodOptions(): array
    {
        return ['AM', 'PM'];
    }

    protected function bookingTherapistId(): int
    {
        if (method_exists($this, 'therapistId')) {
            return $this->therapistId();
        }

        return (int) auth()->id();
    }

    protected function bookingAppointmentRepository(): IAppointmentRepository
    {
        if (isset($this->repository)) {
            return $this->repository;
        }

        return app(IAppointmentRepository::class);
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
        $hourRaw = preg_replace('/\D/', '', $this->newTimeHour) ?? '';
        $minuteRaw = preg_replace('/\D/', '', $this->newTimeMinute) ?? '';

        $hour = $hourRaw === '' ? 9 : (int) $hourRaw;
        $minute = $minuteRaw === '' ? 0 : (int) $minuteRaw;

        $this->newTimeHour = (string) max(1, min(12, $hour));
        $this->newTimeMinute = str_pad((string) max(0, min(59, $minute)), 2, '0', STR_PAD_LEFT);
    }

    protected function syncNewTimeFromFields(): void
    {
        $this->normalizeNewTimeFields();
        $this->newTime = $this->composeNewTime24();
    }

    public function setAppointmentTimePeriod(string $period): void
    {
        $this->newTimePeriod = strtoupper($period) === 'PM' ? 'PM' : 'AM';
        $this->syncNewTimeFromFields();
    }

    protected function populateNewTimeFields(string $time24): void
    {
        $parts = explode(':', substr($time24, 0, 5));
        $hour = isset($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) ? (int) $parts[1] : 0;
        $period = $hour >= 12 ? 'PM' : 'AM';
        $hour12 = $hour % 12;

        if ($hour12 === 0) {
            $hour12 = 12;
        }

        $this->newTimeHour = (string) $hour12;
        $this->newTimeMinute = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
        $this->newTimePeriod = $period;
        $this->newTime = $this->composeNewTime24();
    }

    protected function composeNewTime24(): string
    {
        $hour = max(1, min(12, (int) $this->newTimeHour));
        $minute = max(0, min(59, (int) $this->newTimeMinute));
        $period = strtoupper(trim($this->newTimePeriod));

        if ($period !== 'AM' && $period !== 'PM') {
            $period = 'AM';
        }

        $hour24 = $hour % 12;

        if ($period === 'PM') {
            $hour24 += 12;
        }

        return sprintf('%02d:%02d', $hour24, $minute);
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
     * @return list<array{id: int, name: string, phone: ?string}>
     */
    public function openPatientPicker(): array
    {
        if ($this->patientPickerOptions !== []) {
            return $this->patientPickerOptions;
        }

        $results = app(IPatientRepository::class)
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

        if (property_exists($this, 'currentYear') && property_exists($this, 'currentMonth') && property_exists($this, 'currentDay')) {
            $this->newDate = sprintf(
                '%04d-%02d-%02d',
                $this->currentYear,
                $this->currentMonth,
                $this->currentDay,
            );
        } else {
            $this->newDate = Carbon::now()->format('Y-m-d');
        }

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

        if (property_exists($this, 'showDetail')) {
            $this->showDetail = false;
        }
        if (property_exists($this, 'detailApptId')) {
            $this->detailApptId = 0;
        }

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
        $this->saveAppointment();
    }

    /**
     * @param  array<string, mixed>  $clientData
     */
    protected function applyClientAppointmentDraft(array $clientData): void
    {
        $this->newDate = trim((string) ($clientData['newDate'] ?? ''));
        $this->newTimeHour = (string) ($clientData['newTimeHour'] ?? '');
        $this->newTimeMinute = (string) ($clientData['newTimeMinute'] ?? '');
        $this->newTimePeriod = strtoupper(trim((string) ($clientData['newTimePeriod'] ?? 'AM')));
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
        $locations = $this->therapistLocations;

        if ($this->newLocationType === AppointmentLocationType::Private->value) {
            $this->newTherapistLocationId = '';
        } elseif ($locations->count() === 1) {
            $this->newTherapistLocationId = (string) $locations->first()->id;
        }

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

                app(RescheduleAppointmentAction::class)->execute($data, $this->bookingTherapistId());

                $this->resetAppointmentForm();
                $this->afterAppointmentBookingMutation();

                $this->notifySuccess('Appointment updated.');
                $this->dispatch('close-appointment-modal');

                return;
            }

            $this->authorize('create', AppointmentSchedule::class);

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
            $this->notifyError($e->getMessage());
        }
    }

    protected function afterAppointmentBookingMutation(): void
    {
        if (method_exists($this, 'invalidateCache')) {
            $this->invalidateCache();
        } else {
            GetTherapistAppointmentStatsAction::forgetCache($this->bookingTherapistId());
            $this->dispatch('appointments-updated');
        }

        $this->dispatch('appointment-saved');
    }
}
