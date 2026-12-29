<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Requests\PhysioAppointmentRules;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Http\Controllers\Api\Physio\Support\PhysioAppointments;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Appointments\BookingFormOptionsData;
use App\Http\Data\Physio\Appointments\PatientAppointmentsData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio appointment chain (F13): one patient's visits with their detail modal.
 * Booking field names stay booking* so a 422 matches the React modal.
 */
final class PhysioAppointmentsChainController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PhysioAppointments $booking,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentService $appointmentService,
        private readonly CreateAppointmentAction $create,
    ) {}

    public function show(string $patient): PatientAppointmentsData
    {
        $record = $this->records->patient($patient);
        $profile = auth()->user()?->therapistProfile;

        return PatientAppointmentsData::forPatient(
            $record,
            $this->appointments->listForPatient((int) auth()->id(), (int) $record->id),
            $profile !== null ? TherapistTimezone::current($profile) : TherapistTimezone::DEFAULT,
            BookingFormOptionsData::forLocations($this->booking->clinicLocations(), $this->booking->requiresClinicLocation()),
        )->wrap('data');
    }

    public function store(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient);
        Gate::authorize('create', AppointmentSchedule::class);

        $locations = $this->booking->clinicLocations();
        $request->merge([
            'bookingTherapistLocationId' => AppointmentBookingComposer::resolveLocationIdForSave(
                (string) $request->input('bookingLocationType', ''),
                (string) $request->input('bookingTherapistLocationId', ''),
                $locations,
            ),
            'bookingTime' => AppointmentBookingComposer::composeTime24(
                (string) (int) $request->input('bookingTimeHour'),
                (string) (int) $request->input('bookingTimeMinute'),
                (string) $request->input('bookingTimePeriod'),
            ),
            'bookingNotes' => $request->input('bookingNotes') === '' ? null : $request->input('bookingNotes'),
        ]);

        $requiresClinic = $this->booking->requiresClinicLocation();
        $request->validate(PhysioAppointmentRules::chainBooking($requiresClinic), PhysioAppointmentRules::chainBookingMessages($requiresClinic));

        $locationId = $request->input('bookingTherapistLocationId');
        $this->booking->assertOwnLocation($locations, $locationId, 'bookingTherapistLocationId');

        try {
            $created = $this->create->execute(new CreateAppointmentData(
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

        return MutationResultResource::created((int) $created->id);
    }

    public function destroy(string $patient, string $appointment): JsonResponse
    {
        $record = $this->records->patient($patient);
        $row = $this->booking->appointment($appointment, 'delete');
        abort_unless((int) $row->patient_id === (int) $record->id, 403);

        $this->appointmentService->delete((int) $row->id, (int) auth()->id());

        return MutationResultResource::deleted();
    }
}
