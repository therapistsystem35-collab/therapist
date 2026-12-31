<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Observers;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;

/**
 * Infrastructure cache-invalidation observer.
 * Contains ZERO domain/business logic — only invalidates the versioned
 * analytics read cache (and inactive-patients key) for the therapist.
 */
final class AppointmentScheduleAnalyticsObserver
{
    public function created(AppointmentSchedule $appointment): void
    {
        AnalyticsRepository::forgetTherapist((int) $appointment->therapist_id);
    }

    public function updated(AppointmentSchedule $appointment): void
    {
        AnalyticsRepository::forgetTherapist((int) $appointment->therapist_id);
    }

    public function deleted(AppointmentSchedule $appointment): void
    {
        AnalyticsRepository::forgetTherapist((int) $appointment->therapist_id);
    }
}
