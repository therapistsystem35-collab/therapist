<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAiAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsSnapshotRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminMessagingAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminRevenueAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSessionAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSubscriptionAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistFactsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminUsageAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserDailyActivityRepository;
use App\Domains\Analytics\Admin\Observers\BillingAnalyticsCacheObserver;
use App\Domains\Analytics\Admin\Observers\PaymentAnalyticsCacheObserver;
use App\Domains\Analytics\Admin\Observers\TherapistAnalyticsCacheObserver;
use App\Domains\Analytics\Admin\Repositories\AdminAiAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminAnalyticsSnapshotRepository;
use App\Domains\Analytics\Admin\Repositories\AdminMessagingAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminRevenueAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminSessionAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminSubscriptionAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminTherapistAnalyticsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminTherapistFactsRepository;
use App\Domains\Analytics\Admin\Repositories\AdminUsageAnalyticsRepository;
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
        $this->app->bind(IAdminAnalyticsRepository::class, AdminAnalyticsRepository::class);
        $this->app->bind(IAdminTherapistFactsRepository::class, AdminTherapistFactsRepository::class);
        $this->app->bind(IAdminTherapistAnalyticsRepository::class, AdminTherapistAnalyticsRepository::class);
        $this->app->bind(IAdminPatientAnalyticsRepository::class, AdminPatientAnalyticsRepository::class);
        $this->app->bind(IAdminSessionAnalyticsRepository::class, AdminSessionAnalyticsRepository::class);
        $this->app->bind(IAdminMessagingAnalyticsRepository::class, AdminMessagingAnalyticsRepository::class);
        $this->app->bind(IAdminAiAnalyticsRepository::class, AdminAiAnalyticsRepository::class);
        $this->app->bind(IAdminSubscriptionAnalyticsRepository::class, AdminSubscriptionAnalyticsRepository::class);
        $this->app->bind(IAdminAnalyticsSnapshotRepository::class, AdminAnalyticsSnapshotRepository::class);
        $this->app->bind(IUserDailyActivityRepository::class, UserDailyActivityRepository::class);
        $this->app->bind(IUserActivityHoursRepository::class, UserActivityHoursRepository::class);
        $this->app->bind(IAdminUsageAnalyticsRepository::class, AdminUsageAnalyticsRepository::class);
        $this->app->bind(IAdminRevenueAnalyticsRepository::class, AdminRevenueAnalyticsRepository::class);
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
