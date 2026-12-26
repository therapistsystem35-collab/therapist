<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The detail modal of one visit in a patient's appointment list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientAppointmentDetailData extends Data
{
    public function __construct(
        public string $patientName,
        public string $dateLabel,
        public string $timeLabel,
        public int $durationMinutes,
        public ?string $timezoneName,
        public ?string $timezoneNote,
        public string $typeLabel,
        public string $typeClass,
        public string $locationLabel,
        public bool $isPrivate,
        public string $statusLabel,
        public string $statusValue,
        public bool $isOnline,
        public ?string $phone,
        public ?string $phoneDisplay,
        public ?string $notes,
        public bool $remindersEnabled,
        public bool $canRevertToScheduled,
        public bool $hasStarted,
    ) {}
}
