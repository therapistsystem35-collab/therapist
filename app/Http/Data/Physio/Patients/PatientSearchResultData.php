<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** POST /api/physio/patients/search: the accounts that match the add-patient form, before one is created. */
#[MapName(SnakeCaseMapper::class)]
final class PatientSearchResultData extends Data
{
    /**
     * @param  list<PatientSearchHitData>  $results
     */
    public function __construct(
        public PatientSearchState $state,
        #[DataCollectionOf(PatientSearchHitData::class)]
        public array $results,
        public bool $tooMany,
    ) {}
}
