<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Services\PatientService;
use App\Http\Resources\Api\Physio\PhysioCaseOverviewResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientCaseShowController extends Controller
{
    public function __invoke(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
    ): JsonResponse {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $caseId = SpaEncryptedId::decodeOrAbort($case);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $patients->findForTherapist($patientId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('view', $model);

        $injury = $injuries->findOwnedCaseRowForTherapist(
            $caseId,
            (int) $model->user_id,
            $therapistId,
        );

        abort_if($injury === null, 404);
        Gate::authorize('view', $injury);

        return response()->json([
            'data' => (new PhysioCaseOverviewResource($injury))->resolve(),
        ]);
    }
}
