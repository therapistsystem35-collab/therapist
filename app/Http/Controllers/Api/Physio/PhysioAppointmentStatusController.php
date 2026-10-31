<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Http\Resources\Api\Physio\PhysioAppointmentDetailResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioAppointmentStatusController extends Controller
{
    public function __invoke(
        Request $request,
        string $appointment,
        string $action,
        AppointmentService $appointments,
        AppointmentRepository $repository,
    ): JsonResponse {
        $appointmentId = SpaEncryptedId::decodeOrAbort($appointment);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $repository->findForTherapist($appointmentId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('update', $model);

        try {
            match ($action) {
                'complete' => $appointments->complete($appointmentId, $therapistId),
                'cancel' => $appointments->cancel($appointmentId, $therapistId),
                'miss' => $appointments->markNoShow($appointmentId, $therapistId),
                'revert-scheduled' => $appointments->revertToScheduled($appointmentId, $therapistId),
                default => abort(404),
            };
        } catch (InvalidStatusTransitionException $exception) {
            throw ValidationException::withMessages([
                'status' => [$exception->getMessage()],
            ]);
        }

        $fresh = $repository->findForTherapist($appointmentId, $therapistId);
        abort_if($fresh === null, 404);
        $fresh->loadMissing(['patient.user', 'injury', 'therapistLocation' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'data' => (new PhysioAppointmentDetailResource($fresh))->resolve(),
        ]);
    }
}
