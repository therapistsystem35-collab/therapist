<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Therapists\Audit\TherapistActivityEntityResolver;
use Illuminate\Support\ServiceProvider;

final class TherapistsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(ActivityEntityResolverRegistry $registry, TherapistActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
