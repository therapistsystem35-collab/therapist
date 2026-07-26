<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Therapists\Devices\Interface\Repositories\IDeviceSessionRepository;
use App\Domains\Therapists\Devices\Interface\Services\IDeviceSessionService;
use App\Domains\Therapists\Devices\Repositories\DeviceSessionRepository;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use Illuminate\Support\ServiceProvider;

class DevicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IDeviceSessionRepository::class, DeviceSessionRepository::class);

        $this->app->bind(IDeviceSessionService::class, DeviceSessionService::class);
    }
}
