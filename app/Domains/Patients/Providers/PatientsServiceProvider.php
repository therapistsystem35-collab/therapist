<?php

declare(strict_types=1);

namespace App\Domains\Patients\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Patients\Audit\PatientActivityEntityResolver;
use App\Domains\Patients\Interface\IPatientIdentityAccessRepository;
use App\Domains\Patients\Repositories\PatientIdentityAccessRepository;
use Illuminate\Support\ServiceProvider;

final class PatientsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IPatientIdentityAccessRepository::class, PatientIdentityAccessRepository::class);
        $this->app->bind(\App\Domains\Patients\Interface\IRecentPatientsRepository::class, \App\Domains\Patients\Repositories\RecentPatientsRepository::class);
        $this->app->bind(\App\Domains\Patients\Interface\IRecentPatientsService::class, \App\Domains\Patients\Services\RecentPatientsService::class);
    }

    public function boot(ActivityEntityResolverRegistry $registry, PatientActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
