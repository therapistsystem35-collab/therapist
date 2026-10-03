<?php

declare(strict_types=1);

namespace App\Domains\Users\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Users\Audit\UserActivityEntityResolver;
use Illuminate\Support\ServiceProvider;

final class UsersServiceProvider extends ServiceProvider
{
    public function boot(ActivityEntityResolverRegistry $registry, UserActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
