<?php

declare(strict_types=1);

namespace App\Domains\Users\Interface\Services;

use App\Domains\Users\Models\User;

interface IUserAccountStatusService
{
    /**
     * Whether the account has a user- or admin-chosen login password (not the random
     * placeholder issued before activation). Used for admin read-only password display.
     */
    public function hasKnownPassword(User $user): bool;

    /**
     * Admin set the password on create and sent login-ready WhatsApp (no activation token issued).
     */
    public function wasProvisionedWithAdminPassword(User $user): bool;

    /**
     * Whether an unconsumed activation token exists (token-path onboarding only).
     */
    public function hasPendingActivationToken(User $user): bool;

    /**
     * Whether the user is eligible for an activation resend message.
     */
    public function canReceiveActivationResend(User $user): bool;

    /**
     * Password recovery is only for accounts that completed initial onboarding
     * (first login or consumed activation token), or admin-password provisioning
     * (login-ready WhatsApp, no activation token). Unactivated token-path accounts
     * must use the original activation WhatsApp instead.
     */
    public function canRequestPasswordReset(User $user): bool;
}
