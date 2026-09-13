<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Actions;

use App\Domains\Sessions\Services\SessionService;
use App\Domains\Sessions\Models\WorkoutSession;

class DeleteSessionAction
{
    public function __construct(
        private readonly SessionService $sessionService,
    ) {}

    public function execute(int $sessionId): void
    {
        $session = WorkoutSession::query()->findOrFail($sessionId);

        $this->sessionService->deleteSession($session);
    }
}
