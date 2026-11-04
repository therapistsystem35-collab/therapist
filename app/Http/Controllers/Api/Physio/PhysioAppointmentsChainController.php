<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Spa\AppointmentDetailPayload;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\GetPatientAppointmentChainStatsAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Appointments\Support\AppointmentUpcomingRule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Services\TherapistLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Physio appointment chain (F13). List and detail come from the same payload the Blade page embeds.
 * Booking field names stay booking* so a 422 matches the React modal.
 * Every action takes an optional `date` (Y-m-d), the chain's date filter: `stats` counts that day
 * only, while `appointments` and the calendar `counts` always cover the whole chain.
 */
final class PhysioAppointmentsChainController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentService $appointmentService,
        private readonly CreateAppointmentAction $create,
        private readonly TherapistLocationService $locations,
        private readonly AppointmentReminderEligibility $reminders,
        private readonly GetPatientAppointmentChainStatsAction $chainStats,
        private readonly IAppointmentClock $clock,
    ) {}

    public function show(Request $request, string $patient): JsonResponse
    {
        return response()->json($this->payload($this->patient($patient), $this->filterDate($request)));
    }

    public function store(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient);
        $filterDate = $this->filterDate($request);
        abort_unless(auth()->user()?->can('create', AppointmentSchedule::class) ?? false, 403);

        $locations = $this->clinicLocations();
        $resolved = AppointmentBookingComposer::resolveLocationIdForSave(
            (string) $request->input('bookingLocationType', ''),
            (string) $request->input('bookingTherapistLocationId', ''),
            $locations,
        );
        $request->merge([
            'bookingTherapistLocationId' => $resolved,
            'bookingTime' => $this->time24($request),
            'bookingNotes' => $request->input('bookingNotes') === '' ? null : $request->input('bookingNotes'),
        ]);

        $requiresClinic = AppointmentBookingComposer::clinicLocationSelectionRequired(
            (int) auth()->id(),
            $this->reminders->sendsReminders((int) auth()->id()),
        );

        $request->validate([
            'bookingDate' => ['required', 'date', 'date_format:Y-m-d'],
            'bookingTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
            'bookingTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
            'bookingTimePeriod' => ['required', 'in:AM,PM'],
            'bookingTime' => ['required', 'date_format:H:i'],
            'bookingDuration' => ['required', 'integer', 'min:'.AppointmentFieldGuard::DURATION_MIN, 'max:'.AppointmentFieldGuard::DURATION_MAX],
            'bookingType' => ['required', 'in:'.implode(',', AppointmentType::values())],
            'bookingLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
            'bookingTherapistLocationId' => array_values(array_filter([
                $requiresClinic ? 'required_if:bookingLocationType,clinic' : null,
                'nullable',
                Rule::exists('therapist_locations', 'id')->whereNull('deleted_at'),
            ])),
            'bookingNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ], $requiresClinic ? [
            'bookingTherapistLocationId.required_if' => 'Add a clinic location in Settings > Appointment before booking a clinic appointment.',
        ] : []);

        $locationId = $request->input('bookingTherapistLocationId');
        if (filled($locationId) && ! $locations->contains(fn (mixed $location): bool => (int) $location->id === (int) $locationId)) {
            throw ValidationException::withMessages([
                'bookingTherapistLocationId' => 'Choose one of your clinic locations.',
            ]);
        }

        try {
            $this->create->execute(new CreateAppointmentData(
                therapistId: (int) auth()->id(),
                patientId: (int) $record->id,
                guestPatientName: null,
                date: (string) $request->input('bookingDate'),
                time: (string) $request->input('bookingTime').':00',
                duration: (int) $request->input('bookingDuration'),
                type: AppointmentType::from((string) $request->input('bookingType')),
                injuryId: null,
                notes: $request->input('bookingNotes'),
                locationType: AppointmentLocationType::from((string) $request->input('bookingLocationType')),
                therapistLocationId: filled($locationId) ? (int) $locationId : null,
            ));
        } catch (InvalidAppointmentDataException $exception) {
            throw ValidationException::withMessages(['bookingDate' => $exception->getMessage()]);
        }

        return response()->json($this->payload($record, $filterDate));
    }

    public function destroy(Request $request, string $patient, string $appointment): JsonResponse
    {
        $record = $this->patient($patient);
        $filterDate = $this->filterDate($request);
        $row = AppointmentSchedule::query()->find(EncryptedId::decode($appointment));
        abort_if($row === null, 404);
        abort_unless((int) $row->patient_id === (int) $record->id, 403);
        abort_unless((int) $row->therapist_id === (int) auth()->id(), 403);
        abort_unless(auth()->user()?->can('delete', $row) ?? false, 403);

        $this->appointmentService->delete((int) $row->id, (int) auth()->id());

        return response()->json($this->payload($record, $filterDate));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Patient $patient, ?string $filterDate): array
    {
        $therapistId = (int) auth()->id();
        $rows = $this->appointments->listForPatient($therapistId, (int) $patient->id);
        $rows->loadMissing('patient.user');
        $localNow = AppointmentUpcomingRule::localNow($this->clock, $therapistId);
        $today = substr($localNow, 0, 10);
        $name = trim($patient->fullName());
        $phone = $patient->user?->phone;
        $profile = auth()->user()?->therapistProfile;
        $zone = $profile !== null ? TherapistTimezone::current($profile) : TherapistTimezone::DEFAULT;
        $seed = $rows->first()?->date ?? now();
        $locations = $this->clinicLocations();
        $counts = [];

        $appointments = $rows->map(function (AppointmentSchedule $appointment) use ($name, $phone, $zone, $today, $localNow, &$counts): array {
            $detail = AppointmentDetailPayload::fromModel($appointment, $name, $phone, $zone);
            $date = (string) $detail['date'];
            $counts[$date] = ($counts[$date] ?? 0) + 1;

            return [
                'id' => (string) $detail['editId'],
                'date' => $date,
                'date_label' => $appointment->date->format('D, M j, Y'),
                'time_label' => $detail['timeLabel'],
                'status_value' => $detail['displayStatusValue'],
                'status_label' => $detail['statusLabel'],
                'type_label' => $detail['typeLabel'],
                'type_class' => $detail['typeClass'],
                'duration' => $detail['durationMinutes'],
                'location_label' => $detail['locationLabel'],
                'is_private' => (bool) $detail['isPrivateLocation'],
                'injury_title' => $appointment->injury?->title,
                'notes' => $detail['notes'] !== '' ? $detail['notes'] : null,
                'is_today' => $date === $today,
                'is_upcoming' => AppointmentUpcomingRule::matches($appointment, $localNow),
                'detail' => [
                    'patient_name' => $detail['patientName'],
                    'date_label' => $detail['dateLabel'],
                    'time_label' => $detail['timeLabel'],
                    'duration_minutes' => $detail['durationMinutes'],
                    'timezone_name' => $detail['timezoneFriendlyName'],
                    'timezone_note' => $detail['timezoneMismatchNote'],
                    'type_label' => $detail['typeLabel'],
                    'type_class' => $detail['typeClass'],
                    'location_label' => $detail['locationLabel'],
                    'is_private' => (bool) $detail['isPrivateLocation'],
                    'status_label' => $detail['statusLabel'],
                    'status_value' => $detail['displayStatusValue'],
                    'is_online' => (bool) $detail['isOnlineBooked'],
                    'phone' => $detail['phone'],
                    'phone_display' => $detail['phoneDisplay'],
                    'notes' => $detail['notes'] !== '' ? $detail['notes'] : null,
                    'reminders_enabled' => (bool) $detail['remindersEnabled'],
                ],
            ];
        })->values()->all();

        $initials = strtoupper(substr((string) ($patient->user?->first_name ?? ''), 0, 1))
            .strtoupper(substr((string) ($patient->user?->last_name ?? ''), 0, 1));

        return [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'name' => $name,
            'file_no' => $patient->file_no,
            'initials' => $initials,
            'reminders_enabled' => (bool) $patient->appointment_reminders_enabled,
            'today' => $today,
            'seed' => ['year' => (int) $seed->year, 'month' => (int) $seed->month],
            'counts' => $counts,
            'stats' => $this->chainStats->execute($therapistId, (int) $patient->id, $filterDate, $localNow)->toArray(),
            'appointments' => $appointments,
            'locations' => $locations->map(fn (mixed $location): array => [
                'id' => (string) $location->id,
                'name' => (string) $location->name,
            ])->values()->all(),
            'default_location_id' => AppointmentBookingComposer::defaultLocationId($locations),
            'requires_clinic_location' => AppointmentBookingComposer::clinicLocationSelectionRequired(
                (int) auth()->id(),
                $this->reminders->sendsReminders((int) auth()->id()),
            ),
            'durations' => AppointmentBookingComposer::durationPresetLabels(),
            'types' => AppointmentType::options(),
        ];
    }

    private function filterDate(Request $request): ?string
    {
        $validated = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return $validated['date'] ?? null;
    }

    private function patient(string $encrypted): Patient
    {
        $id = EncryptedId::decode($encrypted);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($id, $therapistId);

        $patient = $this->patients->findForTherapist($id, $therapistId);
        abort_if($patient === null, 404);
        $patient->loadMissing('user');
        abort_unless(auth()->user()?->can('view', $patient) ?? false, 403);

        return $patient;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function clinicLocations(): Collection
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        return $this->locations->locationsForTherapistUser($user)->sortByDesc('is_default')->values();
    }

    private function time24(Request $request): string
    {
        $hour = (int) $request->input('bookingTimeHour');
        $minute = (int) $request->input('bookingTimeMinute');
        $period = strtoupper((string) $request->input('bookingTimePeriod'));
        $hour24 = $hour % 12;
        if ($period === 'PM') {
            $hour24 += 12;
        }

        return sprintf('%02d:%02d', $hour24, $minute);
    }
}
