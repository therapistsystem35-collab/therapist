<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Observers;

use App\Domains\Analytics\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Support\Facades\Cache;

class AppointmentScheduleAnalyticsObserver
{
    public function updated(AppointmentSchedule $appointment): void
    {
        if (! $appointment->wasChanged('status')) {
            return;
        }

        if ($appointment->status !== AppointmentStatus::Completed) {
            return;
        }

        Cache::forget(AnalyticsRepository::inactivePatientsCacheKey((int) $appointment->therapist_id));
    }
}
