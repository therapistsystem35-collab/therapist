<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Domains\Injuries\Support\PhysiotherapyCaseCauses;
use App\Domains\Injuries\Support\PhysiotherapyCaseTitles;
use App\Domains\Injuries\Support\PhysiotherapyInjuryTypes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Type-ahead lists for the case form. Suggestions only: the fields stay free text.
 */
final class CaseSuggestionsResource extends JsonResource
{
    public function __construct()
    {
        parent::__construct(null);
    }

    /**
     * @return array{titles: list<string>, causes: list<string>, injury_types: list<string>}
     */
    public function toArray(Request $request): array
    {
        return [
            'titles' => PhysiotherapyCaseTitles::values(),
            'causes' => PhysiotherapyCaseCauses::values(),
            'injury_types' => PhysiotherapyInjuryTypes::values(),
        ];
    }
}
