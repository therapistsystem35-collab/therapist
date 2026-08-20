<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Injuries\Interface\Repositories\IInjuryDocumentRepository;
use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Interface\Repositories\IPainPointRepository;
use App\Domains\Injuries\Interface\Services\ICaseReferralBackfillService;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Interface\Services\IPainMapService;
use App\Domains\Injuries\Repositories\InjuryDocumentRepository;
use App\Domains\Injuries\Repositories\InjuryRepository;
use App\Domains\Injuries\Repositories\PainPointRepository;
use App\Domains\Injuries\Services\CaseReferralBackfillService;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PainMapService;
use Illuminate\Support\ServiceProvider;

class InjuryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IInjuryRepository::class, InjuryRepository::class);

        $this->app->bind(IInjuryService::class, InjuryService::class);
        $this->app->bind(ICaseReferralBackfillService::class, CaseReferralBackfillService::class);

        $this->app->bind(
            IInjuryDocumentRepository::class,
            InjuryDocumentRepository::class,
        );
        $this->app->bind(
            IInjuryDocumentService::class,
            InjuryDocumentService::class,
        );

        $this->app->bind(IPainPointRepository::class, PainPointRepository::class);
        $this->app->bind(IPainMapService::class, PainMapService::class);
    }
}
