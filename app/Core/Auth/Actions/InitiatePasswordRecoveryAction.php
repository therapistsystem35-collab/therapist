<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Services\PasswordRecoveryService;

final class InitiatePasswordRecoveryAction
{
    public function __construct(
        private readonly PasswordRecoveryService $recoveryService,
    ) {
    }

    public function execute(string $input): bool
    {
        return $this->recoveryService->initiateRecovery($input);
    }
}
