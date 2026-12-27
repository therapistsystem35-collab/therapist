<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/** The pain chart (PainProgressionService::buildChartPayload; keys in camelCase, as the page always read them). */
final class PainProgressionData extends Data
{
    /**
     * @param  list<PainProgressionPointData>  $points
     */
    public function __construct(
        public bool $hasChart,
        #[DataCollectionOf(PainProgressionPointData::class)]
        public array $points,
        public int $totalSessions,
        public int $sessionsWithPainData,
    ) {}
}
