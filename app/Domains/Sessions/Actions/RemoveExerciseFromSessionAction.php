<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Actions;

use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Models\SessionExercise;

class RemoveExerciseFromSessionAction
{
    public function __construct(
        private readonly ISessionExerciseService $sessionExerciseService,
    ) {}

    public function execute(SessionExercise $sessionExercise): void
    {
        $this->sessionExerciseService->remove($sessionExercise);
    }
}
