<?php

declare(strict_types=1);

namespace App\Core\Auth\Contracts;

use App\Domains\Users\Models\User;

interface IPasswordRecoveryService
{
    /**
     * Detect input type, find the user, dispatch the correct recovery channel.
     * Returns true if a recovery was initiated (do not reveal whether user was found).
     */
    public function initiateRecovery(string $input): bool;

    /**
     * Verify a submitted OTP for a given user ID (phone path only).
     * Returns a signed password-reset token on success.
     * Throws PasswordResetOtpException on failure.
     */
    public function verifyOtp(int $userId, string $otp): string;

    /**
     * Enforce OTP send rate limit for a user.
     * Throws PasswordResetRateLimitException if exceeded.
     */
    public function assertOtpSendAllowed(User $user): void;
}
