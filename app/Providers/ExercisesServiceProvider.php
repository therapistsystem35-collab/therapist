<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Exercises\Interface\Repositories\IExerciseProgramRepository;
use App\Domains\Exercises\Interface\Repositories\IExerciseVisibilityRepository;
use App\Domains\Exercises\Interface\Services\IExerciseFrameExtractor;
use App\Domains\Exercises\Interface\Services\IExerciseProgramMediaService;
use App\Domains\Exercises\Interface\Services\IExerciseProgramService;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;
use App\Domains\Exercises\Repositories\ExerciseProgramRepository;
use App\Domains\Exercises\Repositories\ExerciseVisibilityRepository;
use App\Domains\Exercises\Services\ExerciseProgramMediaService;
use App\Domains\Exercises\Services\ExerciseProgramService;
use App\Domains\Exercises\Services\ExerciseVisibilityService;
use App\Domains\Exercises\Services\ImagickExerciseFrameExtractor;
use Illuminate\Support\ServiceProvider;

class ExercisesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IExerciseVisibilityRepository::class, ExerciseVisibilityRepository::class);
        $this->app->bind(IExerciseVisibilityService::class, ExerciseVisibilityService::class);
        $this->app->bind(IExerciseProgramRepository::class, ExerciseProgramRepository::class);
        $this->app->bind(IExerciseFrameExtractor::class, ImagickExerciseFrameExtractor::class);
        $this->app->bind(IExerciseProgramMediaService::class, ExerciseProgramMediaService::class);
        $this->app->bind(IExerciseProgramService::class, ExerciseProgramService::class);
    }
}
