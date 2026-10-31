<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Services\PatientService;
use App\Http\Requests\Api\StorePhysioCaseRequest;
use App\Http\Resources\Api\Physio\PhysioCaseListItemResource;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioPatientCaseStoreController extends Controller
{
    public function __invoke(
        StorePhysioCaseRequest $request,
        string $patient,
        PatientService $patients,
        CreateCaseAction $createCase,
    ): JsonResponse {
        $patientId = SpaEncryptedId::decodeOrAbort($patient);
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $model = $patients->findForTherapist($patientId, $therapistId);

        abort_if($model === null, 404);
        Gate::authorize('update', $model);
        Gate::authorize('create', Injury::class);

        $injury = $createCase->execute(
            $request->toDto((int) $model->user_id, $therapistId),
        );

        return response()->json([
            'data' => (new PhysioCaseListItemResource($injury))->resolve(),
        ], 201);
    }
}
