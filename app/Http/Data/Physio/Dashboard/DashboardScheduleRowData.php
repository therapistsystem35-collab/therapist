<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One of today's appointments (the first five, by time). `time` is the therapist's 24h clock ("09:30"). */
#[MapOutputName(SnakeCaseMapper::class)]
final class DashboardScheduleRowData extends Data
{
    public function __construct(
        public string $id,
        public string $time,
        public string $name,
        public string $typeLabel,
        /** AppointmentStatus value: scheduled, completed, cancelled or missed. */
        public string $status,
        public string $statusLabel,
    ) {}
}
