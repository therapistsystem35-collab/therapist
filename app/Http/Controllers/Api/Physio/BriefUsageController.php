<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Domains\Users\Models\User;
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

        $snapshot = $usage->snapshot((int) $user->id);

        return response()->json(['data' => [
            'enabled' => $snapshot->enabled,
            'used' => $snapshot->used,
            'limit' => $snapshot->limit,
            'percent' => $snapshot->percent,
        ]]);
    }
}
