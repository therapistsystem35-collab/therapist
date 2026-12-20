<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Patients\Models\Patient;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic — only invalidates the versioned
 * analytics read cache for the associated therapist(s) on mutation.
 *
 * Patient updates only bust when therapist ownership changes (or on
 * create/delete/restore). Pin/notes/practice-flag edits do not affect
 * cached analytics metrics.
 */
final class PatientAnalyticsObserver
{
    public function created(Patient $patient): void
    {
        $this->bust((int) $patient->therapist_id);
    }

    public function updated(Patient $patient): void
    {
        if (! $patient->wasChanged('therapist_id')) {
            return;
        }

        $this->bust((int) $patient->getOriginal('therapist_id'));
        $this->bust((int) $patient->therapist_id);
    }

    public function deleted(Patient $patient): void
    {
        $this->bust((int) $patient->therapist_id);
    }

    public function restored(Patient $patient): void
    {
        $this->bust((int) $patient->therapist_id);
    }

    private function bust(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        AnalyticsRepository::bustAnalyticsCache($therapistId);
        // Case status / start and patient links feed unbooked + pending follow-ups.
        AnalyticsRepository::forgetPatientActivityListCaches($therapistId);
    }
}
