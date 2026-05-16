<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Actions;

use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;

class DeleteSessionAction
{
    public function __construct(
        private readonly ISessionService $sessionService,
    ) {}

    public function execute(int $sessionId): void
    {
        $session = WorkoutSession::query()->findOrFail($sessionId);

        $session->exercises()->detach();

        $this->sessionService->deleteSession($session);
    }
}
