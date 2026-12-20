<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Injuries\Models\Injury;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic — only invalidates the versioned
 * analytics read cache for the associated therapist on mutation.
 *
 * Updates bust only when fields used by Analysis metrics change
 * (dates, status, body area, ownership). Referral/notes edits skip.
 * `severity` left this list when the case severity chart was cut — no
 * surviving metric reads it.
 */
final class InjuryAnalyticsObserver
{
    /** @var list<string> */
    private const ANALYTICS_COLUMNS = [
        'injury_date',
        'end_date',
        'status',
        'body_area',
        'therapist_id',
        'user_id',
    ];

    public function created(Injury $injury): void
    {
        $this->bust((int) $injury->therapist_id);
    }

    public function updated(Injury $injury): void
    {
        if (! $injury->wasChanged(self::ANALYTICS_COLUMNS)) {
            return;
        }

        if ($injury->wasChanged('therapist_id')) {
            $this->bust((int) $injury->getOriginal('therapist_id'));
        }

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
        // Case status / start and patient links feed unbooked + pending follow-ups.
        AnalyticsRepository::forgetPatientActivityListCaches($therapistId);
    }
}
