<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Sessions\Interface\Repositories\ISessionRepository;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Repositories\SessionRepository;
use App\Domains\Sessions\Services\SessionService;
use Illuminate\Support\ServiceProvider;

class SessionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ISessionRepository::class, SessionRepository::class);

        $this->app->bind(ISessionService::class, SessionService::class);
    }
}
