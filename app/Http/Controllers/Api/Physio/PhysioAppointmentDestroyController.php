<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioAppointmentDestroyController extends Controller
{
    public function __invoke(
        Request $request,
        string $appointment,
        AppointmentService $appointments,
        AppointmentRepository $repository,
    ): JsonResponse {
        $appointmentId = SpaEncryptedId::decodeOrAbort($appointment);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $repository->findForTherapist($appointmentId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('delete', $model);

        $appointments->delete($appointmentId, $therapistId);

        return response()->json(['ok' => true]);
    }
}
