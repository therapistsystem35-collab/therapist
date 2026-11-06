<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Analytics\Physio\Presenters\PhysioAnalysisPresenter;
use App\Domains\Patients\Models\Patient;
use App\Http\Resources\Physio\Analysis\PhysioAnalysisResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Physio analysis (F16). First paint and charts use the same gates.
 */
final class PhysioAnalysisController
{
    public function __construct(
        private readonly PhysioAnalysisPresenter $payload,
    ) {}

    public function show(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        [$period, $dateFrom, $dateTo] = PhysioPeriodInput::read($request);

        return (new PhysioAnalysisResource($this->payload->show(
            (int) auth()->id(),
            $period,
            $dateFrom,
            $dateTo,
        )))->response();
    }
}
