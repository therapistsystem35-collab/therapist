<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Events;

/**
 * Fired after a therapist's reminder mode/time is persisted.
 * Appointments re-arms upcoming unsent reminders for that therapist.
 */
final readonly class TherapistReminderTimingChanged
{
    public function __construct(
        public int $therapistUserId,
        public ?int $actorId = null,
    ) {}
}
