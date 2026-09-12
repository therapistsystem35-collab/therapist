<?php

declare(strict_types=1);

namespace App\Domains\Users\Services;

use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Interface\Services\IUserAccountStatusService;
use App\Domains\Users\Models\User;

final class UserAccountStatusService implements IUserAccountStatusService
{
    public function hasKnownPassword(User $user): bool
    {
        if ($user->account_claimed_at !== null) {
            return true;
        }

        if ($this->wasProvisionedWithAdminPassword($user)) {
            return true;
        }

        return AccountActivationToken::query()
            ->where('user_id', $user->id)
            ->whereNotNull('consumed_at')
            ->exists();
    }

    public function wasProvisionedWithAdminPassword(User $user): bool
    {
        if ($user->account_claimed_at !== null || $user->portal_enabled_at === null) {
            return false;
        }

        return ! AccountActivationToken::query()
            ->where('user_id', $user->id)
            ->exists();
    }

    public function hasPendingActivationToken(User $user): bool
    {
        return AccountActivationToken::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->exists();
    }

    public function canReceiveActivationResend(User $user): bool
    {
        if ($user->account_claimed_at !== null) {
            return false;
        }

        return $this->hasPendingActivationToken($user);
    }

    public function canRequestPasswordReset(User $user): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        if ($user->account_claimed_at !== null) {
            return true;
        }

        if ($this->wasProvisionedWithAdminPassword($user)) {
            return true;
        }

        if ($user->role === UserRole::Therapist) {
            return false;
        }

        return AccountActivationToken::query()
            ->where('user_id', $user->id)
            ->whereNotNull('consumed_at')
            ->exists();
    }
}
