<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\ResolveAppointmentPatientSelectionAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\ResolveAppointmentPatientSelectionData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Http\Requests\Api\StorePhysioAppointmentRequest;
use App\Http\Resources\Api\Physio\PhysioAppointmentDetailResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioAppointmentStoreController extends Controller
{
    public function __invoke(
        StorePhysioAppointmentRequest $request,
        ResolveAppointmentPatientSelectionAction $resolvePatient,
        CreateAppointmentAction $createAppointment,
    ): JsonResponse {
        Gate::authorize('create', AppointmentSchedule::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $resolved = $resolvePatient->execute(new ResolveAppointmentPatientSelectionData(
            therapistId: $therapistId,
            selectedPatientId: $request->selectedPatientId(),
            typedGuestName: (string) $request->input('guest_patient_name', ''),
        ));

        if ($resolved->patientNotFound) {
            throw ValidationException::withMessages([
                'patient_id' => ['Selected patient was not found.'],
            ]);
        }

        $appointment = $createAppointment->execute(new CreateAppointmentData(
            therapistId: $therapistId,
            patientId: $resolved->patientId,
            guestPatientName: $resolved->guestPatientName,
            date: (string) $request->validated('date'),
            time: (string) $request->validated('time').':00',
            duration: (int) $request->validated('duration'),
            type: AppointmentType::from((string) $request->validated('type')),
            injuryId: null,
            notes: ($notes = trim((string) $request->input('notes', ''))) === '' ? null : $notes,
            locationType: AppointmentLocationType::from((string) $request->validated('location_type')),
            therapistLocationId: $request->therapistLocationId(),
        ));

        $appointment->loadMissing(['patient.user', 'injury', 'therapistLocation' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'data' => (new PhysioAppointmentDetailResource($appointment))->resolve(),
        ], 201);
    }
}
