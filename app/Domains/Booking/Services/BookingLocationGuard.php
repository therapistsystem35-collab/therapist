<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Validation\ValidationException;

/**
 * Spec 5.4.6: every location id coming from the client must belong to the
 * therapist (through the therapistProfile hop) and not be soft deleted. A
 * tampered id is a validation error, never a 500.
 */
final class BookingLocationGuard
{
    public function __construct(private readonly ILocationSettingsRepository $locations) {}

    public function assertOwned(int $therapistUserId, mixed $locationId, string $errorKey = 'location'): TherapistLocation
    {
        $id = is_int($locationId) || (is_string($locationId) && ctype_digit($locationId)) ? (int) $locationId : 0;
        $location = $id > 0 ? $this->locations->findOwnedLocation($therapistUserId, $id) : null;

        if ($location === null) {
            throw ValidationException::withMessages([
                $errorKey => 'That location is not available. Refresh the page and pick one of your current locations.',
            ]);
        }

        return $location;
    }
}
