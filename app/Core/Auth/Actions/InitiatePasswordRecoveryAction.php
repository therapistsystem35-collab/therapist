<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Contracts\IPasswordRecoveryService;

final class InitiatePasswordRecoveryAction
{
    public function __construct(
        private readonly IPasswordRecoveryService $recoveryService,
    ) {
    }

    public function execute(string $input): bool
    {
        return $this->recoveryService->initiateRecovery($input);
    }
}
