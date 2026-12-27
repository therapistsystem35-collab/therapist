<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A visit today in the daily briefing. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BriefingAppointmentData extends Data
{
    public function __construct(
        public string $timeLabel,
        public string $patientName,
        public string $typeLabel,
        public string $status,
    ) {}
}
