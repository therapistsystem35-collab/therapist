<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use Illuminate\Support\ServiceProvider;

class PatientPortalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IPatientPortalRepository::class, PatientPortalRepository::class);
        $this->app->bind(IPatientPortalService::class, PatientPortalService::class);
    }
}
