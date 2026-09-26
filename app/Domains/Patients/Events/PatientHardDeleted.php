<?php

declare(strict_types=1);

namespace App\Domains\Patients\Events;

/**
 * Fired after an admin permanently deletes a patient user and every therapist
 * relationship row. The purge runs through raw deletes and FK cascades, so no
 * model observers fire; listeners use this to invalidate per-therapist caches.
 */
final readonly class PatientHardDeleted
{
    /**
     * @param  list<int>  $therapistUserIds  therapists that had a relationship row
     */
    public function __construct(
        public int $patientUserId,
        public array $therapistUserIds,
    ) {}
}
