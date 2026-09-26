<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Exercises\Interface\Repositories\IExerciseVisibilityRepository;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;
use App\Domains\Exercises\Repositories\ExerciseVisibilityRepository;
use App\Domains\Exercises\Services\ExerciseVisibilityService;
use Illuminate\Support\ServiceProvider;

class ExercisesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IExerciseVisibilityRepository::class, ExerciseVisibilityRepository::class);
        $this->app->bind(IExerciseVisibilityService::class, ExerciseVisibilityService::class);
    }
}
