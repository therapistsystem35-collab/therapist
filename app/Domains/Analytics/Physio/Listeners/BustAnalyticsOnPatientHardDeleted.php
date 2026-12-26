<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Listeners;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Patients\Events\PatientHardDeleted;

/**
 * A patient hard delete removes appointments, cases and sessions without
 * model events, so every affected therapist's analytics caches are dropped here.
 */
final class BustAnalyticsOnPatientHardDeleted
{
    public function handle(PatientHardDeleted $event): void
    {
        foreach ($event->therapistUserIds as $therapistUserId) {
            if ($therapistUserId <= 0) {
                continue;
            }

            AnalyticsRepository::bustAnalyticsCache($therapistUserId);
            AnalyticsRepository::forgetPatientActivityListCaches($therapistUserId);
        }
    }
}
