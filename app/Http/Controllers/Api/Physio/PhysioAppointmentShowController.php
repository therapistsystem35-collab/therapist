<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Http\Resources\Api\Physio\PhysioAppointmentDetailResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioAppointmentShowController extends Controller
{
    public function __invoke(
        Request $request,
        string $appointment,
        AppointmentRepository $repository,
    ): JsonResponse {
        $appointmentId = SpaEncryptedId::decodeOrAbort($appointment);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $repository->findForTherapist($appointmentId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('view', $model);

        $model->loadMissing(['patient.user', 'injury', 'therapistLocation' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'data' => (new PhysioAppointmentDetailResource($model))->resolve(),
        ]);
    }
}
