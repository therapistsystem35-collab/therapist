<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Observers;

use App\Domains\Analytics\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;

class AppointmentScheduleAnalyticsObserver
{
    public function created(AppointmentSchedule $appointment): void
    {
        $this->bust((int) $appointment->therapist_id);
    }

    public function updated(AppointmentSchedule $appointment): void
    {
        $this->bust((int) $appointment->therapist_id);
    }

    public function deleted(AppointmentSchedule $appointment): void
    {
        $this->bust((int) $appointment->therapist_id);
    }

    private function bust(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        AnalyticsRepository::bustAnalyticsCache($therapistId);
    }
}
