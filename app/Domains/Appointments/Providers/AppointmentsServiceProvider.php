<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Appointments\Audit\AppointmentActivityEntityResolver;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkCodeRepository;
use App\Domains\Appointments\Repositories\AppointmentLinkCodeRepository;
use App\Domains\Appointments\Services\InboundSenderTherapistContactResolver;
use App\Domains\Automation\Interface\Support\IInboundSenderContactResolver;
use Illuminate\Support\ServiceProvider;

final class AppointmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IAppointmentLinkCodeRepository::class, AppointmentLinkCodeRepository::class);
        $this->app->bind(IInboundSenderContactResolver::class, InboundSenderTherapistContactResolver::class);
    }

    public function boot(ActivityEntityResolverRegistry $registry, AppointmentActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
