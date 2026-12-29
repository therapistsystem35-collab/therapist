<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The recent patients card. */
#[MapOutputName(SnakeCaseMapper::class)]
final class DashboardRecentPatientsData extends Data
{
    /**
     * @param  list<DashboardRecentPatientData>  $rows
     */
    public function __construct(
        public bool $hasMore,
        public array $rows,
    ) {}
}
