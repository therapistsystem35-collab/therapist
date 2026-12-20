<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Booking setup Actions never accept a therapist id from the caller. The actor
 * is always the authenticated physio therapist (spec 2 rule 7, task 2.3).
 */
trait ResolvesBookingTherapist
{
    protected function therapist(): User
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            throw new AuthorizationException('Only a signed in physiotherapist can change booking settings.');
        }

        return $user;
    }
}
