<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Http\Requests\Api\UpdatePhysioAppointmentScheduleRequest;
use App\Http\Resources\Api\Physio\PhysioAppointmentDetailResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioAppointmentScheduleController extends Controller
{
    public function __invoke(
        UpdatePhysioAppointmentScheduleRequest $request,
        string $appointment,
        AppointmentService $appointments,
        AppointmentRepository $repository,
    ): JsonResponse {
        $appointmentId = SpaEncryptedId::decodeOrAbort($appointment);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $repository->findForTherapist($appointmentId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('update', $model);

        $duration = $request->has('duration')
            ? (int) $request->validated('duration')
            : (int) $model->duration;

        $updated = $appointments->update(new UpdateAppointmentData(
            appointmentId: $appointmentId,
            date: (string) $request->validated('date'),
            time: (string) $request->validated('time').':00',
            duration: $duration,
            type: $model->type,
            injuryId: $model->injury_id !== null ? (int) $model->injury_id : null,
            notes: $model->notes,
            locationType: $model->location_type,
            therapistLocationId: $model->therapist_location_id !== null
                ? (int) $model->therapist_location_id
                : null,
        ), $therapistId);

        $updated->loadMissing(['patient.user', 'injury', 'therapistLocation' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'data' => (new PhysioAppointmentDetailResource($updated))->resolve(),
        ]);
    }
}
