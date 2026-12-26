<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Sessions\Models\WorkoutSession;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic.
 *
 * Session writes bump the analytics version as well as clearing the
 * mid-treatment list. That is deliberately blunter than it used to be: it
 * orphans every period metric key for the therapist on each session save.
 * The alternative is worse — session-dated metrics (exercise library usage,
 * and the pain-change panel in the Clinical insights slot) are versioned
 * period metrics, so without the bump a therapist saves a session and is
 * shown pre-save numbers for up to ANALYTICS_TTL_SECONDS. Correctness over a
 * cache hit, at the scale this runs.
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
        AnalyticsRepository::forgetPatientActivityListCaches($therapistId);
    }
}
