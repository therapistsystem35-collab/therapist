<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Services\PatientService;
use App\Http\Resources\Api\Physio\PhysioPatientListItemResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientShowController extends Controller
{
    public function __invoke(
        Request $request,
        string $patient,
        PatientService $patients,
    ): JsonResponse {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $patients->findForTherapist($patientId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('view', $model);

        $model->loadMissing('user');

        return response()->json([
            'data' => (new PhysioPatientListItemResource($model))->resolve(),
        ]);
    }
}
