<?php

declare(strict_types=1);

namespace App\Core\Security\Interface\Services;

use App\Core\Security\DTO\TurnstileVerificationResult;

interface ITurnstileService
{
    public function verify(string $token, ?string $remoteIp = null): TurnstileVerificationResult;
}
