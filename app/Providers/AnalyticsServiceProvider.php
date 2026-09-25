<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Analytics\Interface\Repositories\IAnalyticsRepository;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use App\Domains\Analytics\Observers\AppointmentScheduleAnalyticsObserver;
use App\Domains\Analytics\Observers\InjuryAnalyticsObserver;
use App\Domains\Analytics\Observers\PatientAnalyticsObserver;
use App\Domains\Analytics\Observers\WorkoutSessionAnalyticsObserver;
use App\Domains\Analytics\Repositories\AnalyticsRepository;
use App\Domains\Analytics\Services\AnalyticsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\ServiceProvider;

class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IAnalyticsRepository::class, AnalyticsRepository::class);
        $this->app->bind(IAnalyticsService::class, AnalyticsService::class);
    }

    public function boot(): void
    {
        AppointmentSchedule::observe(AppointmentScheduleAnalyticsObserver::class);
        Injury::observe(InjuryAnalyticsObserver::class);
        Patient::observe(PatientAnalyticsObserver::class);
        WorkoutSession::observe(WorkoutSessionAnalyticsObserver::class);
    }
}
