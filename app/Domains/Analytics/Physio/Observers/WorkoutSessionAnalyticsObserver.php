<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Sessions\Models\WorkoutSession;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic — only invalidates the versioned
 * analytics read cache for the associated therapist on mutation.
 */
final class WorkoutSessionAnalyticsObserver
{
    public function created(WorkoutSession $session): void
    {
        $this->bust((int) $session->therapist_id);
    }

    public function updated(WorkoutSession $session): void
    {
        $this->bust((int) $session->therapist_id);
    }

    public function deleted(WorkoutSession $session): void
    {
        $this->bust((int) $session->therapist_id);
    }

    private function bust(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        AnalyticsRepository::bustAnalyticsCache($therapistId);
    }
}
