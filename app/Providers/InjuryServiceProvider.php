<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Repositories\InjuryRepository;
use App\Domains\Injuries\Services\InjuryService;
use Illuminate\Support\ServiceProvider;

class InjuryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IInjuryRepository::class, InjuryRepository::class);

        $this->app->bind(IInjuryService::class, InjuryService::class);
    }
}
