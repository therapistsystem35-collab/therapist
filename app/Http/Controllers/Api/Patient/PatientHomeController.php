<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Users\Models\User;
use App\Http\Resources\Api\Patient\PatientPortalHomeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Patient portal home (Batch I) — relationships, access pending, care notices.
 */
final class PatientHomeController extends Controller
{
    public function __invoke(
        Request $request,
        PatientPortalService $portal,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        $viewerId = (int) $user->id;

        // Same one-shot promotion Filament Reports::mount uses.
        $sessionKey = 'patient_portal_promoted_'.$viewerId;
        if (! session()->has($sessionKey)) {
            session()->put($sessionKey, true);
            $portal->promoteNotApplicableReportsAccessForPortalViewer($viewerId);
        }

        $visible = $portal->listVisiblePatientsForViewer($viewerId);

        return response()->json([
            'data' => (new PatientPortalHomeResource([
                'user' => $user,
                'visible' => $visible,
                'active_ids' => $portal->activeRelationshipPatientIds($visible),
                'injury_counts' => $portal->injuryCountsByPatientId($visible),
                'files_count' => $portal->totalFilesCountForPatients($visible),
                'notices' => $portal->pendingCareTeamNoticesForPatients($visible, $viewerId),
            ]))->resolve(),
        ]);
    }
}
