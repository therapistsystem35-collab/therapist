<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use Illuminate\Support\ServiceProvider;

class AppointmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IAppointmentRepository::class, AppointmentRepository::class);

        $this->app->bind(IAppointmentService::class, AppointmentService::class);
    }
}
