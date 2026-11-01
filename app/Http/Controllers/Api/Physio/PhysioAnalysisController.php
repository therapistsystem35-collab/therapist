<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Models\Patient;
use App\Filament\Physio\Support\PhysioAnalysisPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Physio analysis (F16). First paint and charts use the same gates as the Filament page.
 */
final class PhysioAnalysisController
{
    public function __construct(
        private readonly PhysioAnalysisPayload $payload,
    ) {}

    public function show(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        [$period, $dateFrom, $dateTo] = PhysioPeriodInput::read($request);

        return response()->json($this->payload->show(
            (int) auth()->id(),
            $period,
            $dateFrom,
            $dateTo,
        ));
    }
}
