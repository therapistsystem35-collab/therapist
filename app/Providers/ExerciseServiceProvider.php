<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Exercises\Interface\Repositories\IExerciseDocumentRepository;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Exercises\Repositories\ExerciseDocumentRepository;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use Illuminate\Support\ServiceProvider;

final class ExerciseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            IExerciseDocumentRepository::class,
            ExerciseDocumentRepository::class,
        );

        $this->app->bind(
            IExerciseDocumentService::class,
            ExerciseDocumentService::class,
        );
    }
}
