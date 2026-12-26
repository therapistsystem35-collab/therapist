<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class CalendarStatsData extends Data
{
    public function __construct(
        public int $today,
        public int $remainingWeek,
        public int $missedWeek,
    ) {}
}
