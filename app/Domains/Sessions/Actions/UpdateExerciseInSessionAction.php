<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Actions;

use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Sessions\Models\SessionExercise;

class UpdateExerciseInSessionAction
{
    public function __construct(
        private readonly SessionExerciseService $sessionExerciseService,
    ) {}

    public function execute(
        SessionExercise $sessionExercise,
        AddExerciseToSessionData $data
    ): SessionExercise {
        return $this->sessionExerciseService->update($sessionExercise, $data);
    }
}
