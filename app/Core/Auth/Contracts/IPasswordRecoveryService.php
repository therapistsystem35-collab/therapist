<?php

declare(strict_types=1);

namespace App\Core\Auth\Contracts;

use App\Domains\Users\Models\User;

interface IPasswordRecoveryService
{
    /**
     * Detect input type (phone or email), find user, send OTP via
     * correct channel. Returns true always — no enumeration.
     * Throws PasswordResetRateLimitException if rate limit exceeded.
     */
    public function initiateRecovery(string $input): bool;

    /**
     * Verify submitted OTP for user. Returns signed reset token on
     * success. Throws PasswordResetOtpException on failure.
     */
    public function verifyOtp(int $userId, string $otp): string;

    /**
     * Assert OTP send is allowed for user.
     * Throws PasswordResetRateLimitException if exceeded.
     */
    public function assertOtpSendAllowed(User $user): void;
}
