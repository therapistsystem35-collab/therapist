<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One visit in a patient's appointment list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientAppointmentData extends Data
{
    public function __construct(
        public string $id,
        /** Y-m-d */
        public string $date,
        public string $dateLabel,
        public string $timeLabel,
        public string $statusValue,
        public string $statusLabel,
        public string $typeLabel,
        public string $typeClass,
        public int $duration,
        public string $locationLabel,
        public bool $isPrivate,
        public ?string $injuryTitle,
        public ?string $notes,
        public bool $isToday,
        public bool $isUpcoming,
        public bool $isPast,
        public PatientAppointmentDetailData $detail,
    ) {}
}
