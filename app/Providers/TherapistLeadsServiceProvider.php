<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\TherapistLeads\Repositories\Contracts\ITherapistLeadRepository;
use App\Domains\TherapistLeads\Repositories\TherapistLeadRepository;
use Illuminate\Support\ServiceProvider;

class TherapistLeadsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ITherapistLeadRepository::class, TherapistLeadRepository::class);
    }
}
