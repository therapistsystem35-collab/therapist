<?php

declare(strict_types=1);

namespace App\Domains\Patients\Events;

/**
 * Fired after a therapist's patient count increases (create or restore link).
 * Payload carries previous/current counts so the listener can detect threshold
 * crossings without racing a recount.
 */
final readonly class PatientTherapistCountIncreased
{
    public function __construct(
        public int $therapistUserId,
        public int $previousCount,
        public int $currentCount,
    ) {}
}
