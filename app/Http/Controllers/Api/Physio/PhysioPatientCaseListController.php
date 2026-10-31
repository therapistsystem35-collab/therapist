<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Services\PatientService;
use App\Http\Resources\Api\Physio\PhysioCaseListItemResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientCaseListController extends Controller
{
    public function __invoke(
        Request $request,
        string $patient,
        PatientService $patients,
        InjuryService $injuries,
    ): JsonResponse {
        Gate::authorize('viewAny', Injury::class);

        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $patients->findForTherapist($patientId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('view', $model);

        $cases = $injuries->listForPatient((int) $model->user_id, $therapistId);

        return response()->json([
            'data' => PhysioCaseListItemResource::collection($cases)->resolve(),
        ]);
    }
}
