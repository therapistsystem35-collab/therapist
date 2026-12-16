<?php

declare(strict_types=1);

namespace App\Domains\Patients\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Patients\Audit\PatientActivityEntityResolver;
use App\Domains\Patients\Interface\Services\IPatientBookingCodeGenerator;
use App\Domains\Patients\Services\PatientBookingCodeGenerator;
use Illuminate\Support\ServiceProvider;

final class PatientsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IPatientBookingCodeGenerator::class, PatientBookingCodeGenerator::class);
    }

    public function boot(ActivityEntityResolverRegistry $registry, PatientActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
