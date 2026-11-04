<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Support\PhysiotherapyCaseCauses;
use App\Domains\Injuries\Support\PhysiotherapyCaseTitles;
use App\Domains\Injuries\Support\PhysiotherapyInjuryTypes;
use Illuminate\Http\JsonResponse;

/**
 * Type-ahead lists for the case form. Suggestions only: the fields stay free text.
 */
final class PhysioCaseSuggestionsController
{
    public function __invoke(): JsonResponse
    {
        abort_unless(auth()->user()?->isPhysioTherapist() ?? false, 403);

        return response()->json(['data' => [
            'titles' => PhysiotherapyCaseTitles::values(),
            'causes' => PhysiotherapyCaseCauses::values(),
            'injury_types' => PhysiotherapyInjuryTypes::values(),
        ]]);
    }
}
