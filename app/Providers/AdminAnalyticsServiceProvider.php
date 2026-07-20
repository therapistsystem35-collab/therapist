<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\AdminAnalytics\Interface\Repositories\IPatientGrowthRepository;
use App\Domains\AdminAnalytics\Interface\Repositories\ISubscriptionOverviewRepository;
use App\Domains\AdminAnalytics\Interface\Repositories\ITherapistGrowthRepository;
use App\Domains\AdminAnalytics\Interface\Repositories\ITherapistLimitsRepository;
use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use App\Domains\AdminAnalytics\Interface\Services\IAdminDashboardService;
use App\Domains\AdminAnalytics\Repositories\PatientGrowthRepository;
use App\Domains\AdminAnalytics\Repositories\SubscriptionOverviewRepository;
use App\Domains\AdminAnalytics\Repositories\TherapistGrowthRepository;
use App\Domains\AdminAnalytics\Repositories\TherapistLimitsRepository;
use App\Domains\AdminAnalytics\Services\AdminAnalyticsService;
use App\Domains\AdminAnalytics\Services\AdminDashboardService;
use Illuminate\Support\ServiceProvider;

final class AdminAnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ITherapistGrowthRepository::class, TherapistGrowthRepository::class);
        $this->app->bind(IPatientGrowthRepository::class, PatientGrowthRepository::class);
        $this->app->bind(ISubscriptionOverviewRepository::class, SubscriptionOverviewRepository::class);
        $this->app->bind(ITherapistLimitsRepository::class, TherapistLimitsRepository::class);
        $this->app->bind(IAdminAnalyticsService::class, AdminAnalyticsService::class);
        $this->app->bind(IAdminDashboardService::class, AdminDashboardService::class);
    }
}
