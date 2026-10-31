<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Http\Controllers\Api\Patient\Concerns\ResolvesPatientPortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PatientReportsAccessController extends Controller
{
    use ResolvesPatientPortalContext;

    public function approve(
        Request $request,
        string $patient,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
    ): JsonResponse {
        $viewerId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatientRelationship($patient, $viewerId, $portal, $repository);
        $model = $portal->findPatientWithUser((int) $owned->id);
        Gate::authorize('updateReportsAccess', $model);

        $portal->approveReportsAccess((int) $model->id, $viewerId);

        return response()->json(['ok' => true]);
    }

    public function decline(
        Request $request,
        string $patient,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
    ): JsonResponse {
        $viewerId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatientRelationship($patient, $viewerId, $portal, $repository);
        $model = $portal->findPatientWithUser((int) $owned->id);
        Gate::authorize('updateReportsAccess', $model);

        $portal->declineReportsAccess((int) $model->id, $viewerId);

        return response()->json(['ok' => true]);
    }

    public function dismissNotice(
        Request $request,
        string $patient,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
    ): JsonResponse {
        $viewerId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatientRelationship($patient, $viewerId, $portal, $repository);
        $model = $portal->findPatientWithUser((int) $owned->id);
        Gate::authorize('updateReportsAccess', $model);

        $portal->dismissCareTeamNotice((int) $model->id, $viewerId);

        return response()->json(['ok' => true]);
    }
}
