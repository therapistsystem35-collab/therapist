<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserDailyActivityRepository;
use App\Domains\Analytics\Admin\Observers\BillingAnalyticsCacheObserver;
use App\Domains\Analytics\Admin\Observers\PaymentAnalyticsCacheObserver;
use App\Domains\Analytics\Admin\Observers\TherapistAnalyticsCacheObserver;
use App\Domains\Analytics\Admin\Repositories\UserActivityHoursRepository;
use App\Domains\Analytics\Admin\Repositories\UserDailyActivityRepository;
use App\Domains\Analytics\Physio\Listeners\BustAnalyticsOnPatientHardDeleted;
use App\Domains\Analytics\Physio\Observers\AppointmentScheduleAnalyticsObserver;
use App\Domains\Analytics\Physio\Observers\InjuryAnalyticsObserver;
use App\Domains\Analytics\Physio\Observers\PatientAnalyticsObserver;
use App\Domains\Analytics\Physio\Observers\SessionExerciseAnalyticsObserver;
use App\Domains\Analytics\Physio\Observers\WorkoutSessionAnalyticsObserver;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Events\PatientHardDeleted;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IUserDailyActivityRepository::class, UserDailyActivityRepository::class);
        $this->app->bind(IUserActivityHoursRepository::class, UserActivityHoursRepository::class);
    }

    public function boot(): void
    {
        AppointmentSchedule::observe(AppointmentScheduleAnalyticsObserver::class);
        Injury::observe(InjuryAnalyticsObserver::class);
        Patient::observe(PatientAnalyticsObserver::class);
        SessionExercise::observe(SessionExerciseAnalyticsObserver::class);
        WorkoutSession::observe(WorkoutSessionAnalyticsObserver::class);

        // Admin Analytics cache version: therapist and billing changes only.
        User::observe(TherapistAnalyticsCacheObserver::class);
        Subscription::observe(BillingAnalyticsCacheObserver::class);
        SubscriptionPlan::observe(BillingAnalyticsCacheObserver::class);
        Payment::observe(PaymentAnalyticsCacheObserver::class);

        Event::listen(PatientHardDeleted::class, BustAnalyticsOnPatientHardDeleted::class);
    }
}
