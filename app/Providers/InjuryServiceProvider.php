<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Injuries\Interface\Repositories\IInjuryDocumentRepository;
use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Interface\Repositories\IPhysicalAssessmentRepository;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Interface\Services\IPhysicalAssessmentService;
use App\Domains\Injuries\Repositories\InjuryDocumentRepository;
use App\Domains\Injuries\Repositories\InjuryRepository;
use App\Domains\Injuries\Repositories\PhysicalAssessmentRepository;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysicalAssessmentService;
use Illuminate\Support\ServiceProvider;

class InjuryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IInjuryRepository::class, InjuryRepository::class);

        $this->app->bind(IInjuryService::class, InjuryService::class);

        $this->app->bind(
            IInjuryDocumentRepository::class,
            InjuryDocumentRepository::class,
        );
        $this->app->bind(
            IInjuryDocumentService::class,
            InjuryDocumentService::class,
        );

        $this->app->bind(IPhysicalAssessmentRepository::class, PhysicalAssessmentRepository::class);
        $this->app->bind(IPhysicalAssessmentService::class, PhysicalAssessmentService::class);
    }
}
