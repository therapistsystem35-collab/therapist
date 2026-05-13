<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Actions;

use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;

class UpdateSessionAction
{
    public function __construct(
        private readonly ISessionService $sessionService,
    ) {}

    public function execute(
        WorkoutSession $session,
        UpdateSessionData $data
    ): WorkoutSession {
        return $this->sessionService->updateSession($session, $data);
    }
}
