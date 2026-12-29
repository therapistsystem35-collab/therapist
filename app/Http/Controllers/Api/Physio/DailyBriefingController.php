<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Therapists\Actions\GetDailyBriefingAction;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Shell\DailyBriefingViewData;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/physio/daily-briefing — opens the daily briefing sheet: loads GetDailyBriefingAction and marks it
 * seen for today (today: PhysioDailyBriefing::loadForOpen(), called once the sheet is already open).
 * POST, not GET, because opening it records "seen today".
 */
final class DailyBriefingController
{
    public function __invoke(GetDailyBriefingAction $action, DailyBriefingSeenStore $seenStore): JsonResponse
    {
        $user = PhysioRecords::therapist();

        $data = $action->execute($user->loadMissing('therapistProfile'));
        $seenStore->markSeenToday((int) $user->id);

        return new JsonResponse(['data' => DailyBriefingViewData::forBriefing($data)]);
    }
}
