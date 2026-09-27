<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Support\Facades\DB;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic.
 *
 * The "Exercise library usage" panel is a versioned period metric read from
 * this pivot, so prescribing, editing or removing an exercise has to bump the
 * version — without this the panel served stale rows for up to
 * AnalyticsRepository::ANALYTICS_TTL_SECONDS after the write that changed it.
 *
 * The pivot carries no therapist_id: ownership comes from the parent session.
 * A bulk case delete detaches rows without firing model events, which is safe
 * here because it deletes the sessions and the case in the same breath and
 * those observers bump the version.
 */
final class SessionExerciseAnalyticsObserver
{
    public function created(SessionExercise $sessionExercise): void
    {
        $this->bust($sessionExercise);
    }

    public function updated(SessionExercise $sessionExercise): void
    {
        $this->bust($sessionExercise);
    }

    public function deleted(SessionExercise $sessionExercise): void
    {
        $this->bust($sessionExercise);
    }

    private function bust(SessionExercise $sessionExercise): void
    {
        $therapistId = $this->therapistIdFor((int) $sessionExercise->session_id);

        if ($therapistId <= 0) {
            return;
        }

        AnalyticsRepository::bustAnalyticsCache($therapistId);
    }

    /**
     * Resolved with a single-column read rather than the `session` relation:
     * saving a session's exercises writes one pivot row per exercise, so this
     * runs several times per save and must stay cheap.
     */
    private function therapistIdFor(int $sessionId): int
    {
        if ($sessionId <= 0) {
            return 0;
        }

        return (int) DB::table('workout_sessions')
            ->where('id', $sessionId)
            ->value('therapist_id');
    }
}
