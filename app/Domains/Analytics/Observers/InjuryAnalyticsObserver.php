<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Observers;

use App\Domains\Analytics\Repositories\AnalyticsRepository;
use App\Domains\Injuries\Models\Injury;

class InjuryAnalyticsObserver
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
