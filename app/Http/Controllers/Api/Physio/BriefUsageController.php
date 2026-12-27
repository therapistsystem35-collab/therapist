<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Shell\BriefUsageData;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/physio/brief-usage — the sidebar "Case briefs" meter.
 */
final class BriefUsageController
{
    public function __invoke(CaseAgentBriefUsageRepository $usage): JsonResponse
    {
        $user = PhysioRecords::therapist();

        return new JsonResponse(['data' => BriefUsageData::forSnapshot($usage->snapshot((int) $user->id))]);
    }
}
