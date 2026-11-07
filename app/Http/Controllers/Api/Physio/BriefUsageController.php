<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\Physio\Shell\BriefUsageResource;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/physio/brief-usage — the sidebar "Case briefs" meter (today: CaseAgentBriefUsageMeter).
 */
final class BriefUsageController
{
    public function __invoke(CaseAgentBriefUsageRepository $usage): JsonResponse
    {
        $user = PhysioRecords::therapist();

        return (new BriefUsageResource($usage->snapshot((int) $user->id)))->response();
    }
}
