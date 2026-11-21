<?php

declare(strict_types=1);

namespace App\Domains\Settings\Providers;

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Repositories\MaintenanceModeRepository;
use Illuminate\Support\ServiceProvider;

final class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one maintenance_mode read per request (or queued job), never shared across them.
        $this->app->scoped(IMaintenanceModeRepository::class, MaintenanceModeRepository::class);
    }
}
