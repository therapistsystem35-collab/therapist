<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Http\Resources\Physio\Cases\CaseSuggestionsResource;
use Illuminate\Http\JsonResponse;

/**
 * Type-ahead lists for the case form. Suggestions only: the fields stay free text.
 */
final class PhysioCaseSuggestionsController
{
    public function __invoke(): JsonResponse
    {
        abort_unless(auth()->user()?->isPhysioTherapist() ?? false, 403);

        return (new CaseSuggestionsResource)->response();
    }
}
