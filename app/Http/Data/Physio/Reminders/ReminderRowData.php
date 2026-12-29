<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Reminders;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One reminder. `patient_id` is an EncryptedId, set only while the patient is still the therapist's own. */
#[MapName(SnakeCaseMapper::class)]
final class ReminderRowData extends Data
{
    /**
     * @param  list<ReminderStepData>  $steps
     */
    public function __construct(
        public string $key,
        public string $patientName,
        public ?string $patientId,
        public string $appointment,
        public string $appointmentTime,
        public string $location,
        /** A TherapistReminderLabel value. */
        public string $label,
        public ?string $hint,
        #[DataCollectionOf(ReminderStepData::class)]
        public array $steps,
        public int $progress,
        public ?string $latestEvent,
        /** Upcoming only: the appointment day the row is grouped under, and its heading. */
        public ?string $dayKey,
        public ?string $dayLabel,
        /** Upcoming Scheduled only: when the reminder goes out. */
        public ?string $sendsAt,
    ) {}
}
