<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

/**
 * One step of the reminder tracker on the therapist Reminders page (scheduled, sent, delivered,
 * read). $time is set only on a reached step, already formatted in the practice zone. $problem
 * marks the step where delivery failed; $waiting marks the delivery step of a sent reminder whose
 * delivery report has not come after the wait (No confirmation yet).
 */
final readonly class TherapistReminderStepData
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $reached,
        public ?string $time,
        public bool $problem,
        public bool $waiting = false,
    ) {}
}
