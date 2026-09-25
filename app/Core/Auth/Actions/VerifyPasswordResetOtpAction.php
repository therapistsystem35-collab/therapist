<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Contracts\IPasswordRecoveryService;
use App\Core\Auth\Exceptions\PasswordResetOtpException;

final class VerifyPasswordResetOtpAction
{
    public function __construct(
        private readonly IPasswordRecoveryService $recoveryService,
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
