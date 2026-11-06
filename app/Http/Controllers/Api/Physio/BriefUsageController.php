<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Domains\Users\Models\User;
use App\Http\Resources\Physio\Shell\BriefUsageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/physio/brief-usage — the sidebar "Case briefs" meter (today: CaseAgentBriefUsageMeter).
 */
final class BriefUsageController
{
    public function __invoke(Request $request, CaseAgentBriefUsageRepository $usage): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return (new BriefUsageResource($usage->snapshot((int) $user->id)))->response();
    }
}
