<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Events;

/**
 * Fired after a therapist's practice time zone is persisted.
 * Appointments re-arms upcoming reminders and auto-close jobs, whose
 * instants are read in the practice zone.
 */
final readonly class TherapistTimezoneChanged
{
    public function __construct(
        public int $therapistUserId,
        public string $previousTimezone,
        public string $timezone,
        public ?int $actorId = null,
    ) {}
}
