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
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Requests\PhysioAppointmentRules;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\EditBookingRequestDetailsAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\EditBookingRequestDetailsData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Presentation\AppointmentCalendarFeed;
use App\Domains\Booking\Requests\BookingRequestDecisionRules;
use App\Domains\Booking\Services\BookingCapacityProbeService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Services\BookingUntoldPatients;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Http\Controllers\Api\Physio\Support\PhysioAppointments;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Appointments\BookingFormOptionsData;
use App\Http\Data\Physio\Appointments\BookingRequestSheetData;
use App\Http\Data\Physio\Appointments\CalendarFeedData;
use App\Http\Data\Physio\Appointments\CalendarPatientSearchData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio appointments calendar (F14).
 * Booking field names stay new* so a 422 matches the React booking modal. A clinic time over the
 * booking capacity is a 422 on `confirm_capacity` until the client repeats it with `confirm_capacity: true`.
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
        private readonly BookingLockService $bookingLock,
        private readonly PhysioAppointments $booking,
        private readonly PhysioRecords $records,
        private readonly PhysioPatientListRepository $patientSearch,
        private readonly BookingRequestSheetService $requests,
        private readonly AcceptBookingRequestAction $acceptRequest,
        private readonly RejectBookingRequestAction $rejectRequest,
        private readonly EditBookingRequestDetailsAction $editDetails,
    ) {}

    public function show(Request $request, AppointmentClock $clock): CalendarFeedData
    {
        $validated = $request->validate(PhysioAppointmentRules::feed());
        $therapistId = (int) auth()->id();
        $patientId = $this->ownedPatientId($validated['patient'] ?? null);

        return CalendarFeedData::forRange(
            events: $this->feed->events(
                therapistId: $therapistId,
                rangeStart: (string) $validated['start'],
                rangeEnd: (string) $validated['end'],
                statusFilter: (string) ($validated['status'] ?? 'all'),
                locationFilter: (string) ($validated['location'] ?? 'all'),
                sourceFilter: (string) ($validated['source'] ?? 'all'),
                patientId: $patientId,
                guestName: filled($validated['guest'] ?? null) ? (string) $validated['guest'] : null,
            ),
            now: $clock->nowFor($therapistId)->format(AppointmentCalendarFeed::WALL_FORMAT),
            stats: $this->stats->execute($therapistId),
            bookingEnabled: (bool) config('booking.enabled'),
            options: $this->bookingOptions(),
        )->wrap('data');
    }

    public function searchPatients(Request $request): CalendarPatientSearchData
    {
        $therapistId = (int) auth()->id();
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return CalendarPatientSearchData::forMatches(collect(), [])->wrap('data');
        }

        return CalendarPatientSearchData::forMatches(
            $this->patientSearch->searchForTherapist($therapistId, $term, 8),
            $this->appointments->searchGuestNames($therapistId, $term, 5),
        )->wrap('data');
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', AppointmentSchedule::class);
        $therapistId = (int) auth()->id();
        $patientId = $this->validatedBooking($request);

        $locationType = AppointmentLocationType::from((string) $request->input('newLocationType'));
        $locationId = filled($request->input('newTherapistLocationId')) ? (int) $request->input('newTherapistLocationId') : null;
        $time = (string) $request->input('newTime').':00';
        $duration = (int) $request->input('newDuration');

        // The capacity check and the write run under the therapist's booking lock, the same one patient
        // bookings take, so a patient request cannot fill the slot between the check and the insert.
        DB::transaction(function () use ($request, $therapistId, $patientId, $locationType, $locationId, $time, $duration): void {
            $this->bookingLock->acquireForTherapist($therapistId);

            if (! $request->boolean('confirm_capacity') && $locationType === AppointmentLocationType::Clinic) {
                $this->assertWithinCapacity($therapistId, $locationId, (string) $request->input('newDate'), $time, $duration, null);
            }

            try {
                $this->create->execute(new CreateAppointmentData(
                    therapistId: $therapistId,
                    patientId: $patientId,
                    guestPatientName: $patientId === null ? trim((string) $request->input('newPatient')) : null,
                    date: (string) $request->input('newDate'),
                    time: $time,
                    duration: $duration,
                    type: AppointmentType::from((string) $request->input('newType')),
                    injuryId: null,
                    notes: $request->input('newNotes'),
                    locationType: $locationType,
                    therapistLocationId: $locationId,
                ));
            } catch (InvalidAppointmentDataException $exception) {
                throw ValidationException::withMessages(['newDate' => $exception->getMessage()]);
            }
        });

        GetTherapistAppointmentStatsAction::forgetCache($therapistId);

        return MutationResultResource::of(['saved' => true]);
    }

    /**
     * The Edit form of the detail modal: the booking modal's fields over an existing appointment, in any status.
     * A cancelled appointment takes its notes only (it is restored first to change anything else). The clinic
     * capacity is asked about only when the time, length or place changes, so a note on a visit booked over
     * capacity saves without the question. The linked case stays while the patient does (AppointmentService).
     */
    public function update(Request $request, string $appointment): JsonResponse
    {
        $row = $this->booking->appointment($appointment, 'update');
        $therapistId = (int) auth()->id();

        if ($row->status === AppointmentStatus::Cancelled) {
            $request->validate(PhysioAppointmentRules::cancelledEdit());
            $this->appointmentService->update($this->keepSchedule($row, notes: filled($request->input('newNotes')) ? (string) $request->input('newNotes') : null), $therapistId);

            return MutationResultResource::of(['saved' => true]);
        }

        $patientId = $this->validatedBooking($request);
        $locationType = AppointmentLocationType::from((string) $request->input('newLocationType'));
        $locationId = filled($request->input('newTherapistLocationId')) ? (int) $request->input('newTherapistLocationId') : null;
        $date = (string) $request->input('newDate');
        $time = (string) $request->input('newTime').':00';
        $duration = (int) $request->input('newDuration');
        $slotChanged = $row->date->format('Y-m-d') !== $date
            || substr((string) $row->time, 0, 5) !== substr($time, 0, 5)
            || (int) $row->duration !== $duration
            || $row->location_type !== $locationType
            || ($row->therapist_location_id !== null ? (int) $row->therapist_location_id : null) !== $locationId;

        DB::transaction(function () use ($request, $row, $therapistId, $patientId, $locationType, $locationId, $date, $time, $duration, $slotChanged): void {
            $this->bookingLock->acquireForTherapist($therapistId);

            if ($slotChanged && ! $request->boolean('confirm_capacity') && $locationType === AppointmentLocationType::Clinic) {
                $this->assertWithinCapacity($therapistId, $locationId, $date, $time, $duration, (int) $row->id);
            }

            try {
                $this->appointmentService->update(new UpdateAppointmentData(
                    appointmentId: (int) $row->id,
                    date: $date,
                    time: $time,
                    duration: $duration,
                    type: AppointmentType::from((string) $request->input('newType')),
                    injuryId: $row->injury_id !== null ? (int) $row->injury_id : null,
                    notes: $request->input('newNotes'),
                    locationType: $locationType,
                    therapistLocationId: $locationId,
                    updatePatient: true,
                    patientId: $patientId,
                    guestPatientName: $patientId === null ? trim((string) $request->input('newPatient')) : null,
                ), $therapistId);
            } catch (InvalidAppointmentDataException $exception) {
                throw ValidationException::withMessages(['newDate' => $exception->getMessage()]);
            }
        });

        GetTherapistAppointmentStatsAction::forgetCache($therapistId);

        return MutationResultResource::of(['saved' => true]);
    }

    public function move(Request $request, string $appointment): JsonResponse
    {
        $row = $this->booking->appointment($appointment, 'update');
        $validated = $request->validate(PhysioAppointmentRules::move());
        $therapistId = (int) auth()->id();

        $time = strlen((string) $validated['time']) === 5 ? $validated['time'].':00' : (string) $validated['time'];
        $duration = isset($validated['duration']) ? (int) $validated['duration'] : (int) $row->duration;
        $locationId = $row->therapist_location_id !== null ? (int) $row->therapist_location_id : null;

        // Same lock as store(): the capacity check and the move are one decision.
        DB::transaction(function () use ($request, $row, $validated, $therapistId, $time, $duration, $locationId): void {
            $this->bookingLock->acquireForTherapist($therapistId);

            if (! $request->boolean('confirm_capacity') && $row->location_type === AppointmentLocationType::Clinic) {
                $this->assertWithinCapacity($therapistId, $locationId, (string) $validated['date'], $time, $duration, (int) $row->id);
            }

            $this->appointmentService->update(new UpdateAppointmentData(
                appointmentId: (int) $row->id,
                date: (string) $validated['date'],
                time: $time,
                duration: $duration,
                type: $row->type,
                injuryId: $row->injury_id !== null ? (int) $row->injury_id : null,
                notes: $row->notes,
                locationType: $row->location_type,
                therapistLocationId: $locationId,
            ), $therapistId);
        });
        GetTherapistAppointmentStatsAction::forgetCache($therapistId);

        return MutationResultResource::of(['saved' => true]);
    }

    public function destroy(string $appointment): JsonResponse
    {
        $row = $this->booking->appointment($appointment, 'delete');
        $this->appointmentService->delete((int) $row->id, (int) auth()->id());
        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        return MutationResultResource::deleted();
    }

    public function rememberView(Request $request): JsonResponse
    {
        $validated = $request->validate(PhysioAppointmentRules::calendarView());
        PhysioUiPrefs::rememberCalendarView((string) $validated['view']);

        return MutationResultResource::of(['saved' => true]);
    }

    public function requests(): BookingRequestSheetData
    {
        $therapistId = (int) auth()->id();

        return BookingRequestSheetData::forSheet($this->requests->rows($therapistId), $this->requests->recentlyBooked($therapistId), app(BookingUntoldPatients::class)->rows($therapistId))->wrap('data');
    }

    /** "Message on WhatsApp" was pressed for a returning patient: they are no longer "not told". */
    public function patientTold(string $bookingRequest, BookingUntoldPatients $untold): JsonResponse
    {
        return MutationResultResource::of(['told' => $untold->markTold((int) auth()->id(), EncryptedId::decode($bookingRequest))]);
    }

    /** Corrects an open request: the names, and the day and time. A refusal is a 422 on the field at fault. */
    public function editRequestDetails(Request $request, string $bookingRequest): JsonResponse
    {
        $validated = $request->validate(BookingRequestDecisionRules::details());

        $result = $this->editDetails->execute(new EditBookingRequestDetailsData(
            requestId: EncryptedId::decode($bookingRequest),
            fullName: (string) ($validated['full_name'] ?? ''),
            bookingFor: (string) ($validated['booking_for'] ?? ''),
            guardianName: $validated['guardian_name'] ?? null,
            date: $validated['date'] ?? null,
            time: $validated['time'] ?? null,
        ));

        if (! $result->ok()) {
            throw ValidationException::withMessages([$result->field => $result->message]);
        }

        if ($result->moved) {
            GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());
        }

        return MutationResultResource::of(['saved' => true]);
    }

    /** A request that was not accepted (handled, expired, slot full, …) is a 422 on `request` with the reason. */
    public function acceptRequest(Request $request, string $bookingRequest): JsonResponse
    {
        $validated = $request->validate(BookingRequestDecisionRules::accept());

        $choice = (string) ($validated['choice'] ?? '');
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
            relationship: $validated['relationship'] ?? null,
            fullName: filled($validated['full_name'] ?? null) ? trim((string) $validated['full_name']) : null,
            patientId: $fileId,
            relationshipNote: $validated['relationship_note'] ?? null,
            guardianName: $validated['guardian_name'] ?? null,
        ));
        GetTherapistAppointmentStatsAction::forgetCache((int) auth()->id());

        if (! $result->accepted()) {
            throw ValidationException::withMessages(['request' => $result->message]);
        }

        return MutationResultResource::of(['result' => $result->status]);
    }

    public function rejectRequests(Request $request): JsonResponse
    {
        $validated = $request->validate(BookingRequestDecisionRules::reject());

        $result = $this->rejectRequest->execute(new RejectBookingRequestData(
            requestIds: array_map(
                fn (string $id): int => EncryptedId::decode($id),
                $validated['ids'],
            ),
            reasonCode: (string) $validated['reason'],
            otherText: $validated['text'] ?? null,
        ));

        return MutationResultResource::of([
            'rejected' => count($result->rejectedIds),
            'skipped' => count($result->skippedIds),
            'expired' => count($result->expiredIds),
        ]);
    }

    private function bookingOptions(): BookingFormOptionsData
    {
        return BookingFormOptionsData::forLocations($this->booking->clinicLocations(), $this->booking->requiresClinicLocation());
    }

    /**
     * Normalises and validates the booking modal's `new*` fields (create and edit); answers the picked patient
     * file's id, or null for a walk-in name.
     */
    private function validatedBooking(Request $request): ?int
    {
        $locations = $this->booking->clinicLocations();
        $request->merge([
            'newTherapistLocationId' => AppointmentBookingComposer::resolveLocationIdForSave(
                (string) $request->input('newLocationType', ''),
                (string) $request->input('newTherapistLocationId', ''),
                $locations,
            ),
            'newTime' => AppointmentBookingComposer::composeTime24(
                (string) (int) $request->input('newTimeHour'),
                (string) (int) $request->input('newTimeMinute'),
                (string) $request->input('newTimePeriod'),
            ),
            'newNotes' => $request->input('newNotes') === '' ? null : $request->input('newNotes'),
        ]);

        $patientId = $this->ownedPatientId($request->input('selectedPatientId'));
        $request->validate(PhysioAppointmentRules::calendarBooking($this->booking->requiresClinicLocation(), $patientId !== null));
        $this->booking->assertOwnLocation($locations, $request->input('newTherapistLocationId'), 'newTherapistLocationId');

        return $patientId;
    }

    /** The appointment as it is, with only its notes replaced. */
    private function keepSchedule(AppointmentSchedule $row, ?string $notes): UpdateAppointmentData
    {
        return new UpdateAppointmentData(
            appointmentId: (int) $row->id,
            date: $row->date->format('Y-m-d'),
            time: (string) $row->time,
            duration: (int) $row->duration,
            type: $row->type,
            injuryId: $row->injury_id !== null ? (int) $row->injury_id : null,
            notes: $notes,
            locationType: $row->location_type,
            therapistLocationId: $row->therapist_location_id !== null ? (int) $row->therapist_location_id : null,
        );
    }

    private function assertWithinCapacity(int $therapistId, ?int $locationId, string $date, string $time, int $duration, ?int $excludeId): void
    {
        if ($this->capacity->probe($therapistId, $locationId, $date, $time, $duration, $excludeId) !== null) {
            throw ValidationException::withMessages([
                'confirm_capacity' => __('physio.appointments_page.this_time_is_over_the_clinic_booking_capacity'),
            ]);
        }
    }

    private function ownedPatientId(mixed $encrypted): ?int
    {
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        return (int) $this->records->patient($encrypted)->id;
    }
}
