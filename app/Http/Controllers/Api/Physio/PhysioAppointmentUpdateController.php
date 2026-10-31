<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Actions\ResolveAppointmentPatientSelectionAction;
use App\Domains\Appointments\DTO\ResolveAppointmentPatientSelectionData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Http\Requests\Api\UpdatePhysioAppointmentRequest;
use App\Http\Resources\Api\Physio\PhysioAppointmentDetailResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioAppointmentUpdateController extends Controller
{
    public function __invoke(
        UpdatePhysioAppointmentRequest $request,
        string $appointment,
        AppointmentService $appointments,
        AppointmentRepository $repository,
        ResolveAppointmentPatientSelectionAction $resolvePatient,
    ): JsonResponse {
        $appointmentId = SpaEncryptedId::decodeOrAbort($appointment);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $repository->findForTherapist($appointmentId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('update', $model);

        $updatePatient = $request->boolean('update_patient');
        $patientId = null;
        $guestName = null;

        if ($updatePatient) {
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

            $patientId = $resolved->patientId;
            $guestName = $resolved->guestPatientName;
        }

        $updated = $appointments->update(new UpdateAppointmentData(
            appointmentId: $appointmentId,
            date: (string) $request->validated('date'),
            time: (string) $request->validated('time').':00',
            duration: (int) $request->validated('duration'),
            type: AppointmentType::from((string) $request->validated('type')),
            injuryId: $model->injury_id !== null ? (int) $model->injury_id : null,
            notes: ($notes = trim((string) $request->input('notes', ''))) === '' ? null : $notes,
            locationType: AppointmentLocationType::from((string) $request->validated('location_type')),
            therapistLocationId: $request->therapistLocationId(),
            updatePatient: $updatePatient,
            patientId: $patientId,
            guestPatientName: $guestName,
        ), $therapistId);

        $updated->loadMissing(['patient.user', 'injury', 'therapistLocation' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'data' => (new PhysioAppointmentDetailResource($updated))->resolve(),
        ]);
    }
}
