<?php

declare(strict_types=1);

namespace App\Domains\Booking\Policies;

use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Users\Models\User;

/**
 * Spec 15.5.2: a therapist sees and acts only on requests addressed to them. Nothing else
 * is allowed: requests are created by the public flow and the portal, never through a
 * policy gated path, and are never deleted from the UI (the purge job strips them).
 */
class BookingRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, BookingRequest $bookingRequest): bool
    {
        return $this->owns($user, $bookingRequest);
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
     * Accept or reject. Own request only. Whether it is still pending is the Action's check under
     * the row lock, so two tabs get "already handled" rather than a policy error.
     */
    public function decide(User $user, BookingRequest $bookingRequest): bool
    {
        return $this->owns($user, $bookingRequest);
    }

    private function owns(User $user, BookingRequest $bookingRequest): bool
    {
        return $user->isPhysioTherapist() && (int) $bookingRequest->therapist_id === (int) $user->id;
    }
}
