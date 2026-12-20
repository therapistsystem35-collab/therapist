<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;

/**
 * Result of one authorize+load pass for patient → case → session.
 * Stored in RequestMemo so nested section loads reuse the same row set.
 */
final readonly class ResolvedPhysioSessionOwnership
{
    public function __construct(
        public Patient $patient,
        public Injury $case,
        public WorkoutSession $session,
    ) {}

    public function patientId(): int
    {
        return (int) $this->patient->id;
    }

    public function caseId(): int
    {
        return (int) $this->case->id;
    }

    public function sessionId(): int
    {
        return (int) $this->session->id;
    }
}
