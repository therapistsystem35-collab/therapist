<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Appointments\Audit\AppointmentActivityEntityResolver;
use App\Domains\Appointments\Interface\Repositories\IAppointmentChainStatsRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkClickRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkCodeRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageReadRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Interface\Repositories\IReminderBackfillSourceRepository;
use App\Domains\Appointments\Interface\Repositories\ITherapistReminderReadRepository;
use App\Domains\Appointments\Repositories\AppointmentLinkClickRepository;
use App\Domains\Appointments\Repositories\AppointmentLinkCodeRepository;
use App\Domains\Appointments\Repositories\AppointmentReminderMessageReadRepository;
use App\Domains\Appointments\Repositories\AppointmentReminderMessageRepository;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Repositories\ReminderBackfillSourceRepository;
use App\Domains\Appointments\Repositories\TherapistReminderReadRepository;
use App\Domains\Appointments\Services\InboundSenderTherapistContactResolver;
use App\Domains\Automation\Interface\Support\IInboundSenderContactResolver;
use Illuminate\Support\ServiceProvider;

final class AppointmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IAppointmentLinkCodeRepository::class, AppointmentLinkCodeRepository::class);
        $this->app->bind(IAppointmentReminderMessageRepository::class, AppointmentReminderMessageRepository::class);
        $this->app->bind(IAppointmentLinkClickRepository::class, AppointmentLinkClickRepository::class);
        $this->app->bind(IAppointmentReminderMessageReadRepository::class, AppointmentReminderMessageReadRepository::class);
        $this->app->bind(IReminderBackfillSourceRepository::class, ReminderBackfillSourceRepository::class);
        $this->app->bind(ITherapistReminderReadRepository::class, TherapistReminderReadRepository::class);
        $this->app->bind(IAppointmentChainStatsRepository::class, AppointmentRepository::class);
        $this->app->bind(IInboundSenderContactResolver::class, InboundSenderTherapistContactResolver::class);
    }

    public function boot(ActivityEntityResolverRegistry $registry, AppointmentActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
