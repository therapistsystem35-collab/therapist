<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Sessions\Models\WorkoutSession;

/**
 * Infrastructure cache-invalidation observer.
 *
 * Session writes do NOT bump the analytics version counter (that orphaned
 * ~10 period metric keys on every session save). Only the inactive-patients
 * list is cleared; avg-sessions-per-case may lag up to ANALYTICS_TTL_SECONDS.
 */
final class WorkoutSessionAnalyticsObserver
{
    public function created(WorkoutSession $session): void
    {
        $this->forgetInactive((int) $session->therapist_id);
    }

    public function updated(WorkoutSession $session): void
    {
        $this->forgetInactive((int) $session->therapist_id);
    }

    public function deleted(WorkoutSession $session): void
    {
        $this->forgetInactive((int) $session->therapist_id);
    }

    private function forgetInactive(int $therapistId): void
    {
        AnalyticsRepository::forgetInactivePatientsCache($therapistId);
    }
}
