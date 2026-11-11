<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Domains\Therapists\Services\TherapistUsageService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\Physio\Shell\BriefUsageResource;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/physio/brief-usage — sidebar meters for patients, storage and case briefs.
 */
final class BriefUsageController
{
    public function __invoke(
        CaseAgentBriefUsageRepository $briefUsage,
        TherapistUsageService $quotaUsage,
    ): JsonResponse {
        $user = PhysioRecords::therapist();
        $therapistId = (int) $user->id;

        return (new BriefUsageResource([
            'briefs' => $briefUsage->snapshot($therapistId),
            'quota' => $quotaUsage->snapshotForTherapist($therapistId),
        ]))->response();
    }
}
