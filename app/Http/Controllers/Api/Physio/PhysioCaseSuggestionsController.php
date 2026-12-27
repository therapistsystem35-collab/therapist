<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\CaseSuggestionsData;
use Illuminate\Http\JsonResponse;

/**
 * Type-ahead lists for the case form. Suggestions only: the fields stay free text.
 */
final class PhysioCaseSuggestionsController
{
    public function __invoke(): JsonResponse
    {
        PhysioRecords::therapist();

        return new JsonResponse(['data' => CaseSuggestionsData::lists()]);
    }
}
