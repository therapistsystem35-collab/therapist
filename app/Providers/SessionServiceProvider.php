<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Sessions\Interface\Repositories\ISessionRepository;
use App\Domains\Sessions\Interface\Services\IPainProgressionService;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Repositories\SessionExerciseRepository;
use App\Domains\Sessions\Repositories\SessionRepository;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Sessions\Services\SessionService;
use Illuminate\Support\ServiceProvider;

class SessionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ISessionRepository::class, SessionRepository::class);

        $this->app->bind(ISessionService::class, SessionService::class);

        $this->app->bind(
            ISessionExerciseRepository::class,
            SessionExerciseRepository::class
        );

        $this->app->bind(
            ISessionExerciseService::class,
            SessionExerciseService::class
        );

        $this->app->bind(
            IPainProgressionService::class,
            PainProgressionService::class,
        );
    }
}
