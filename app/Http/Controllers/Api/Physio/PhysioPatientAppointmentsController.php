<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Http\Resources\Api\Physio\PhysioAppointmentDetailResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientAppointmentsController extends Controller
{
    public function __invoke(
        Request $request,
        string $patient,
        AppointmentRepository $appointments,
        PatientRepository $patients,
    ): JsonResponse {
        Gate::authorize('viewAny', AppointmentSchedule::class);

        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $owned = $patients->findByOwningTherapist($patientId, $therapistId);

        abort_if($owned === null, 404);
        Gate::authorize('view', $owned);

        $rows = $appointments->listForPatient($therapistId, $patientId);
        $rows->loadMissing(['patient.user', 'injury', 'therapistLocation' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'data' => PhysioAppointmentDetailResource::collection($rows)->resolve(),
        ]);
    }
}
