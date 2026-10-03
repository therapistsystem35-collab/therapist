<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Appointments\Audit\AppointmentActivityEntityResolver;
use Illuminate\Support\ServiceProvider;

final class AppointmentsServiceProvider extends ServiceProvider
{
    public function boot(ActivityEntityResolverRegistry $registry, AppointmentActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
