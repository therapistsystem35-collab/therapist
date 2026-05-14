<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Actions;

use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;

class CreateSessionAction
{
    public function __construct(
        private readonly ISessionService $sessionService,
    ) {}

    public function execute(CreateSessionData $data): WorkoutSession
    {
        return $this->sessionService->createForCase($data);
    }
}
