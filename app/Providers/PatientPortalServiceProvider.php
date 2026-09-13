<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use Illuminate\Support\ServiceProvider;

class PatientPortalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PatientPortalActivationService::class);
    }
}
