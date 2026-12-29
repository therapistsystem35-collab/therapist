<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class AppointmentLastSessionData extends Data
{
    public function __construct(
        /** Y-m-d */
        public string $date,
        public string $dateLabel,
    ) {}
}
