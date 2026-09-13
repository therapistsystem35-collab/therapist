<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Injuries\Models\Injury;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic — only invalidates the versioned
 * analytics read cache for the associated therapist on mutation.
 */
final class InjuryAnalyticsObserver
{
    public function created(Injury $injury): void
    {
        $this->bust((int) $injury->therapist_id);
    }

    public function updated(Injury $injury): void
    {
        $this->bust((int) $injury->therapist_id);
    }

    public function deleted(Injury $injury): void
    {
        $this->bust((int) $injury->therapist_id);
    }

    private function bust(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        AnalyticsRepository::bustAnalyticsCache($therapistId);
    }
}
