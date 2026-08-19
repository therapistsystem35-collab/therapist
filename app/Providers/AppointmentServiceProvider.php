<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderRecipientResolver;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderTemplateResolver;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentReminderRecipientResolver;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentReminderTemplateResolver;
use App\Domains\Appointments\Services\AppointmentService;
use Illuminate\Support\ServiceProvider;

class AppointmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IAppointmentRepository::class, AppointmentRepository::class);

        $this->app->bind(IAppointmentService::class, AppointmentService::class);

        $this->app->bind(IAppointmentReminderRepository::class, AppointmentReminderRepository::class);

        $this->app->bind(IAppointmentReminderService::class, AppointmentReminderService::class);

        $this->app->bind(
            IAppointmentReminderRecipientResolver::class,
            AppointmentReminderRecipientResolver::class,
        );

        $this->app->bind(
            IAppointmentReminderTemplateResolver::class,
            AppointmentReminderTemplateResolver::class,
        );
    }
}
