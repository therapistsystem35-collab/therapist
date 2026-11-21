<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Providers;

use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Interface\Services\ITherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Interface\Support\ITherapistLeadImportReader;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Services\TherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadXlsxReader;
use Illuminate\Support\ServiceProvider;

final class TherapistLeadsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ITherapistLeadRepository::class, TherapistLeadRepository::class);
        $this->app->bind(ITherapistLeadImportReader::class, TherapistLeadXlsxReader::class);
        $this->app->bind(ITherapistLeadImportService::class, TherapistLeadImportService::class);
    }
}
