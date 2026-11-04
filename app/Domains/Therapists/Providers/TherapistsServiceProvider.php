<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Therapists\Audit\TherapistActivityEntityResolver;
use App\Domains\Therapists\Interface\ITherapistIdentityPermissionRepository;
use App\Domains\Therapists\Repositories\TherapistIdentityPermissionRepository;
use Illuminate\Support\ServiceProvider;

final class TherapistsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ITherapistIdentityPermissionRepository::class, TherapistIdentityPermissionRepository::class);
    }

    public function boot(ActivityEntityResolverRegistry $registry, TherapistActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
