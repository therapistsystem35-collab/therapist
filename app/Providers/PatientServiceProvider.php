<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Patients\Interface\Repositories\IMedicationRepository;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Repositories\MedicationRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Services\PatientService;
use Illuminate\Support\ServiceProvider;

class PatientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IPatientRepository::class, PatientRepository::class);

        $this->app->bind(IPatientService::class, PatientService::class);

        $this->app->bind(IMedicationRepository::class, MedicationRepository::class);

        $this->app->bind(IMedicationService::class, MedicationService::class);
    }
}
