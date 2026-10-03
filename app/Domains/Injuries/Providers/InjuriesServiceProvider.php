<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Injuries\Audit\InjuryActivityEntityResolver;
use Illuminate\Support\ServiceProvider;

final class InjuriesServiceProvider extends ServiceProvider
{
    public function boot(ActivityEntityResolverRegistry $registry, InjuryActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
