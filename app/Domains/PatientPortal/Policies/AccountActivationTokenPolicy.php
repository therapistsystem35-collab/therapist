<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Policies;

use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Models\User;

/**
 * Covers operational create/resend of activation tokens (patient or therapist).
 * Public consume/inspect stays token-based — never Gate-protect ActivateAccountController.
 */
final class AccountActivationTokenPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function view(User $user, AccountActivationToken $token): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }
}
