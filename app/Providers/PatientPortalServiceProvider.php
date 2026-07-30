<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Interface\Services\INotificationVisibleUserResolver;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\PatientPortal\Interface\Services\IPatientReportViewService;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\PatientPortal\Services\NotificationVisibleUserResolver;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\PatientPortal\Services\PatientReportViewService;
use Illuminate\Support\ServiceProvider;

class PatientPortalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IPatientPortalRepository::class, PatientPortalRepository::class);
        $this->app->bind(IPatientPortalService::class, PatientPortalService::class);
        $this->app->bind(IPatientReportViewService::class, PatientReportViewService::class);
        $this->app->bind(IAccountActivationService::class, AccountActivationService::class);
        $this->app->bind(INotificationVisibleUserResolver::class, NotificationVisibleUserResolver::class);
        $this->app->singleton(PatientPortalActivationService::class);
    }
}
