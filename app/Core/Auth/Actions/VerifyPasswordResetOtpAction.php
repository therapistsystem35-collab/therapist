<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Exceptions\PasswordResetOtpException;
use App\Core\Auth\Services\PasswordRecoveryService;

final class VerifyPasswordResetOtpAction
{
    public function __construct(
        private readonly PasswordRecoveryService $recoveryService,
    ) {
    }

    /**
     * @throws PasswordResetOtpException
     */
    public function execute(int $userId, string $otp): string
    {
        return $this->recoveryService->verifyOtp($userId, $otp);
    }
}
