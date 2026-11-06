<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Therapists\Actions\GetDailyBriefingAction;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;
use App\Http\Resources\Physio\Shell\DailyBriefingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/physio/daily-briefing — opens the daily briefing sheet: loads GetDailyBriefingAction and marks it
 * seen for today (today: PhysioDailyBriefing::loadForOpen(), called once the sheet is already open).
 * POST, not GET, because opening it records "seen today".
 */
final class DailyBriefingController
{
    public function __invoke(Request $request, GetDailyBriefingAction $action, DailyBriefingSeenStore $seenStore): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        $data = $action->execute($user->loadMissing('therapistProfile'));
        $seenStore->markSeenToday((int) $user->id);

        return (new DailyBriefingResource($data))->response();
    }
}
