<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Core\Support\PhysioUiPrefs;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Services\BookingCapacityProbeService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Filament\Physio\Support\AppointmentCalendarFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Physio appointments calendar (F14). Events come from the same feed as the Filament page.
 * Booking field names stay new* so a 422 matches the Livewire modal.
 */
final class PhysioCalendarController
{
    public function __construct(
        private readonly AppointmentCalendarFeed $feed,
        private readonly GetTherapistAppointmentStatsAction $stats,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentService $appointmentService,
        private readonly CreateAppointmentAction $create,
        private readonly BookingCapacityProbeService $capacity,
        private readonly TherapistLocationService $locations,
        private readonly AppointmentReminderEligibility $reminders,
        private readonly PhysioPatientListRepository $patientSearch,
        private readonly PatientService $patients,
        private readonly BookingRequestSheetService $requests,
        private readonly AcceptBookingRequestAction $acceptRequest,
        private readonly RejectBookingRequestAction $rejectRequest,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $request->validate([
            'start' => ['required', 'string'],
            'end' => ['required', 'string'],
            'status' => ['nullable', 'in:all,scheduled,completed,cancelled,missed'],
            'location' => ['nullable', 'in:all,clinic,private'],
            'source' => ['nullable', 'in:all,online'],
            'patient' => ['nullable', 'string'],
            'guest' => ['nullable', 'string', 'max:150'],
        ]);

        $patientId = $this->ownedPatientId($request->input('patient'));

        return response()->json([
            'events' => $this->forSpa($this->feed->events(
                therapistId: (int) auth()->id(),
                rangeStart: (string) $request->input('start'),
                rangeEnd: (string) $request->input('end'),
                statusFilter: (string) $request->input('status', 'all'),
                locationFilter: (string) $request->input('location', 'all'),
                sourceFilter: (string) $request->input('source', 'all'),
                patientId: $patientId,
                guestName: filled($request->input('guest')) ? (string) $request->input('guest') : null,
            )),
            'labels' => [
                'onlineBooked' => __('booking.physio_calendar.online_badge'),
                'requestStatus' => __('booking.physio_calendar.request_status'),
                'requestOpen' => __('booking.physio_calendar.request_open'),
            ],
            'now' => app(\App\Domains\Appointments\Interface\Services\IAppointmentClock::class)
                ->nowFor((int) auth()->id())
                ->format(AppointmentCalendarFeed::WALL_FORMAT),
            'stats' => [
                'today' => $this->stats->todayCount((int) auth()->id()),
                'remaining_week' => $this->stats->remainingWeekCount((int) auth()->id()),
                'missed_week' => $this->stats->missedWeekCount((int) auth()->id()),
            ],
            'booking_enabled' => (bool) config('booking.enabled'),
            'locations' => $this->clinicLocations()->map(fn (mixed $location): array => [
                'id' => (string) $location->id,
                'name' => (string) $location->name,
            ])->values()->all(),
            'default_location_id' => AppointmentBookingComposer::defaultLocationId($this->clinicLocations()),
            'requires_clinic_location' => AppointmentBookingComposer::clinicLocationSelectionRequired(
                (int) auth()->id(),
                $this->reminders->sendsReminders((int) auth()->id()),
            ),
            'durations' => AppointmentBookingComposer::durationPresetLabels(),
            'types' => AppointmentType::options(),
        ]);
    }

    public function searchPatients(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $patients = $this->patientSearch
            ->searchForTherapist((int) auth()->id(), $term, 8)
            ->map(fn (mixed $patient): array => [
                'key' => 'patient-'.EncryptedId::encode((int) $patient->id),
                'kind' => 'patient',
                'id' => EncryptedId::encode((int) $patient->id),
                'name' => trim(implode(' ', array_filter([
                    $patient->user?->first_name,
                    $patient->user?->middle_name,
                    $patient->user?->last_name,
                ], static fn (mixed $part): bool => filled($part)))),
                'phone' => $patient->user?->phone,
            ])
            ->values()
            ->all();

        $guests = array_map(
            fn (string $name): array => [
                'key' => 'guest-'.$name,
                'kind' => 'guest',
                'id' => '',
                'name' => $name,
                'phone' => null,
            ],
            $this->appointments->searchGuestNames((int) auth()->id(), $term, 5),
        );

        return response()->json(['results' => [...$patients, ...$guests]]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create', AppointmentSchedule::class) ?? false, 403);
        $this->prepareBooking($request);

        $patientId = $this->ownedPatientId($request->input('selectedPatientId'));
        $rules = [
            'newDate' => ['required', 'date_format:Y-m-d'],
            'newTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
            'newTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
            'newTimePeriod' => ['required', 'in:AM,PM'],
            'newTime' => ['required', 'date_format:H:i'],
            'newDuration' => ['required', 'integer', 'min:'.AppointmentFieldGuard::DURATION_MIN, 'max:'.AppointmentFieldGuard::DURATION_MAX],
            'newType' => ['required', 'in:'.implode(',', AppointmentType::values())],
            'newLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
            'newTherapistLocationId' => array_values(array_filter([
                AppointmentBookingComposer::clinicLocationSelectionRequired((int) auth()->id(), $this->reminders->sendsReminders((int) auth()->id()))
                    ? 'required_if:newLocationType,clinic' : null,
                'nullable',
                Rule::exists('therapist_locations', 'id')->whereNull('deleted_at'),
            ])),
            'newNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ];
        if ($patientId !== null) {
            $rules['selectedPatientId'] = ['required', 'string'];
        } else {
            $rules['newPatient'] = ['required', 'string', 'min:2', 'max:'.AppointmentFieldGuard::GUEST_NAME_MAX];
        }
        $request->validate($rules);

        $this->assertOwnLocation($request->input('newTherapistLocationId'));
        $warning = $this->capacityWarning($request, null);
        if ($warning !== null) {
            return response()->json(['needs_confirm' => true, 'capacity' => $warning]);
        }

        try {
            $this->create->execute(new CreateAppointmentData(
                therapistId: (int) auth()->id(),
                patientId: $patientId,
                guestPatientName: $patientId === null ? trim((string) $request->input('newPatient')) : null,
                date: (string) $request->input('newDate'),
                time: (string) $request->input('newTime').':00',
                duration: (int) $request->input('newDuration'),
                type: AppointmentType::from((string) $request->input('newType')),
                injuryId: null,
                notes: $request->input('newNotes'),
                locationType: AppointmentLocationType::from((string) $request->input('newLocationType')),
                therapistLocationId: filled($request->input('newTherapistLocationId')) ? (int) $request->input('newTherapistLocationId') : null,
            ));
        } catch (InvalidAppointmentDataException $exception) {
            throw ValidationException::withMessages(['newDate' => $exception->getMessage()]);
        }

        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        return response()->json(['saved' => true]);
    }

    public function move(Request $request, string $appointment): JsonResponse
    {
        $row = $this->appointment($appointment);
        abort_unless(auth()->user()?->can('update', $row) ?? false, 403);
        $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'duration' => ['nullable', 'integer', 'min:'.AppointmentFieldGuard::DURATION_MIN, 'max:'.AppointmentFieldGuard::DURATION_MAX],
            'confirm_capacity' => ['nullable', 'boolean'],
        ]);

        $time = strlen((string) $request->input('time')) === 5
            ? (string) $request->input('time').':00'
            : (string) $request->input('time');
        $duration = $request->filled('duration') ? (int) $request->input('duration') : (int) $row->duration;

        if (! $request->boolean('confirm_capacity') && $row->location_type === AppointmentLocationType::Clinic) {
            $warning = $this->capacity->probe(
                (int) auth()->id(),
                $row->therapist_location_id !== null ? (int) $row->therapist_location_id : null,
                (string) $request->input('date'),
                $time,
                $duration,
                (int) $row->id,
            );
            if ($warning !== null) {
                return response()->json(['needs_confirm' => true, 'capacity' => $warning]);
            }
        }

        $this->appointmentService->update(new UpdateAppointmentData(
            appointmentId: (int) $row->id,
            date: (string) $request->input('date'),
            time: $time,
            duration: $duration,
            type: $row->type,
            injuryId: $row->injury_id !== null ? (int) $row->injury_id : null,
            notes: $row->notes,
            locationType: $row->location_type,
            therapistLocationId: $row->therapist_location_id !== null ? (int) $row->therapist_location_id : null,
        ), (int) auth()->id());
        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        return response()->json(['saved' => true]);
    }

    public function destroy(string $appointment): JsonResponse
    {
        $row = $this->appointment($appointment);
        abort_unless(auth()->user()?->can('delete', $row) ?? false, 403);
        $this->appointmentService->delete((int) $row->id, (int) auth()->id());
        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        return response()->json(['deleted' => true]);
    }

    public function rememberView(Request $request): JsonResponse
    {
        $request->validate(['view' => ['required', 'in:day,week,month']]);
        PhysioUiPrefs::rememberCalendarView((string) $request->input('view'));

        return response()->json(['saved' => true]);
    }

    public function requests(): JsonResponse
    {
        abort_unless((bool) config('booking.enabled'), 404);
        $rows = array_map(function (array $row): array {
            $row['id'] = EncryptedId::encode((int) $row['id']);
            $row['accept']['choices'] = array_map(function (array $choice): array {
                if (str_starts_with((string) $choice['value'], 'book_file:')) {
                    $choice['value'] = 'book_file:'.EncryptedId::encode((int) substr((string) $choice['value'], 10));
                }

                return $choice;
            }, $row['accept']['choices'] ?? []);

            return $row;
        }, $this->requests->rows((int) auth()->id()));

        return response()->json([
            'rows' => $rows,
            'reasons' => collect(BookingRejectReason::cases())->map(fn (BookingRejectReason $reason): array => [
                'value' => $reason->value,
                'label' => $reason->label(),
            ])->all(),
        ]);
    }

    public function acceptRequest(Request $request, string $bookingRequest): JsonResponse
    {
        abort_unless((bool) config('booking.enabled'), 404);
        $request->validate([
            'choice' => ['nullable', 'string'],
            'relationship' => ['nullable', 'string', 'max:100'],
            'relationship_note' => ['nullable', 'string', 'max:100'],
            'full_name' => ['nullable', 'string', 'max:150'],
        ]);

        $choice = (string) $request->input('choice', '');
        $resolution = BookingAcceptResolution::Auto;
        $fileId = null;
        if ($choice !== '') {
            if (str_starts_with($choice, 'book_file:')) {
                $resolution = BookingAcceptResolution::BookFile;
                $fileId = EncryptedId::decode(substr($choice, 10));
            } else {
                $resolution = BookingAcceptResolution::from($choice);
            }
        }

        $result = $this->acceptRequest->execute(new AcceptBookingRequestData(
            requestId: EncryptedId::decode($bookingRequest),
            resolution: $resolution,
            relationship: $request->input('relationship'),
            fullName: filled($request->input('full_name')) ? trim((string) $request->input('full_name')) : null,
            patientId: $fileId,
            relationshipNote: $request->input('relationship_note'),
        ));
        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        return response()->json([
            'result' => $result->status,
            'message' => $result->message,
        ]);
    }

    public function rejectRequests(Request $request): JsonResponse
    {
        abort_unless((bool) config('booking.enabled'), 404);
        $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string'],
            'reason' => ['required', 'in:'.implode(',', BookingRejectReason::values())],
            'text' => ['nullable', 'string', 'max:'.BookingRejectReason::OTHER_MAX_LENGTH],
        ]);

        $result = $this->rejectRequest->execute(new RejectBookingRequestData(
            requestIds: array_map(
                fn (string $id): int => EncryptedId::decode($id),
                $request->input('ids'),
            ),
            reasonCode: (string) $request->input('reason'),
            otherText: $request->input('text'),
        ));

        return response()->json([
            'rejected' => count($result->rejectedIds),
            'skipped' => count($result->skippedIds),
            'expired' => count($result->expiredIds),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @return list<array<string, mixed>>
     */
    private function forSpa(array $events): array
    {
        return array_map(function (array $event): array {
            $props = is_array($event['extendedProps'] ?? null) ? $event['extendedProps'] : [];
            if (isset($props['appointment_id'])) {
                $props['appointment_id'] = EncryptedId::encode((int) $props['appointment_id']);
            }
            if (isset($props['request_id'])) {
                $props['request_id'] = EncryptedId::encode((int) $props['request_id']);
            }
            unset($props['injury_id']);
            if (is_array($props['detail'] ?? null)) {
                $detail = $props['detail'];
                $detail['id'] = $detail['editId'] ?? null;
                unset($detail['editId'], $detail['patientId'], $detail['injuryId'], $detail['therapistLocationId'], $detail['patientUrl']);
                $props['detail'] = $detail;
            }
            $event['extendedProps'] = $props;

            return $event;
        }, $events);
    }

    private function prepareBooking(Request $request): void
    {
        $locations = $this->clinicLocations();
        $resolved = AppointmentBookingComposer::resolveLocationIdForSave(
            (string) $request->input('newLocationType', ''),
            (string) $request->input('newTherapistLocationId', ''),
            $locations,
        );
        $hour = (int) $request->input('newTimeHour');
        $minute = (int) $request->input('newTimeMinute');
        $hour24 = $hour % 12;
        if (strtoupper((string) $request->input('newTimePeriod')) === 'PM') {
            $hour24 += 12;
        }
        $request->merge([
            'newTherapistLocationId' => $resolved,
            'newTime' => sprintf('%02d:%02d', $hour24, $minute),
            'newNotes' => $request->input('newNotes') === '' ? null : $request->input('newNotes'),
        ]);
    }

    /**
     * @return array{capacity: int, appointments: int, holds: int, peak: int}|null
     */
    private function capacityWarning(Request $request, ?int $excludeId): ?array
    {
        if ($request->boolean('confirm_capacity') || (string) $request->input('newLocationType') !== AppointmentLocationType::Clinic->value) {
            return null;
        }

        return $this->capacity->probe(
            (int) auth()->id(),
            filled($request->input('newTherapistLocationId')) ? (int) $request->input('newTherapistLocationId') : null,
            (string) $request->input('newDate'),
            (string) $request->input('newTime').':00',
            (int) $request->input('newDuration'),
            $excludeId,
        );
    }

    private function assertOwnLocation(mixed $locationId): void
    {
        if (! filled($locationId)) {
            return;
        }

        $owns = $this->clinicLocations()->contains(fn (mixed $location): bool => (int) $location->id === (int) $locationId);
        if (! $owns) {
            throw ValidationException::withMessages(['newTherapistLocationId' => 'Choose one of your clinic locations.']);
        }
    }

    private function ownedPatientId(mixed $encrypted): ?int
    {
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        $id = EncryptedId::decode($encrypted);
        $patient = $this->patients->findForTherapist($id, (int) auth()->id());
        abort_if($patient === null, 403);

        return (int) $patient->id;
    }

    private function appointment(string $encrypted): AppointmentSchedule
    {
        $row = $this->appointments->findForTherapist(EncryptedId::decode($encrypted), (int) auth()->id());
        abort_if($row === null, 404);

        return $row;
    }

    /**
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    private function clinicLocations(): \Illuminate\Support\Collection
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        return $this->locations->locationsForTherapistUser($user)->sortByDesc('is_default')->values();
    }
}
