<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The counts above the physio patients list (PhysioPatientListRepository::summaryForTherapist). */
#[MapName(SnakeCaseMapper::class)]
final class PatientListStatsData extends Data
{
    public function __construct(
        public int $caseload,
        public int $openCases,
        public int $closedCases,
        public int $pinnedCount,
        public int $pinLimit,
    ) {}
}
