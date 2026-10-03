<?php

declare(strict_types=1);

namespace App\Domains\Booking\Policies;

use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Users\Models\User;

/**
 * Deny-by-default stub. Real rules land in T7 (spec 15.5.2: therapists act only
 * on their own requests, patient panel users only on their own).
 *
 * Deliberately denies everything rather than allowing anything provisionally: a
 * permissive stub that outlives its task is how cross-tenant access gets shipped.
 * Until T7, nothing in the app calls these — no UI and no routes exist yet.
 */
class BookingRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, BookingRequest $bookingRequest): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, BookingRequest $bookingRequest): bool
    {
        return false;
    }

    public function delete(User $user, BookingRequest $bookingRequest): bool
    {
        return false;
    }

    /**
     * Therapist decision actions (accept / reject). T7 scopes these to
     * `booking_requests.therapist_id === $user->id` plus a pending-status check.
     */
    public function decide(User $user, BookingRequest $bookingRequest): bool
    {
        return false;
    }
}
