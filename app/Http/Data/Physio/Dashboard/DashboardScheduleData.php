<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Today's schedule card. */
#[MapOutputName(SnakeCaseMapper::class)]
final class DashboardScheduleData extends Data
{
    /**
     * @param  list<DashboardScheduleRowData>  $rows
     */
    public function __construct(
        /** More than the five rows below are booked today. */
        public bool $hasMore,
        public ?DashboardNextVisitData $next,
        /** Today has appointments but none still scheduled ahead. */
        public bool $doneForToday,
        public array $rows,
    ) {}
}
