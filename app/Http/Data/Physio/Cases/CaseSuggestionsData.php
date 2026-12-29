<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Domains\Injuries\Support\PhysiotherapyCaseCauses;
use App\Domains\Injuries\Support\PhysiotherapyCaseTitles;
use App\Domains\Injuries\Support\PhysiotherapyInjuryTypes;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/case-suggestions: the suggestion lists of the case form. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseSuggestionsData extends Data
{
    /**
     * @param  list<string>  $titles
     * @param  list<string>  $causes
     * @param  list<string>  $injuryTypes
     */
    public function __construct(
        public array $titles,
        public array $causes,
        public array $injuryTypes,
    ) {}

    public static function lists(): self
    {
        return new self(
            titles: PhysiotherapyCaseTitles::values(),
            causes: PhysiotherapyCaseCauses::values(),
            injuryTypes: PhysiotherapyInjuryTypes::values(),
        );
    }
}
