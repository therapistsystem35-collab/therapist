<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Support\Collection;

interface ILocationSettingsRepository
{
    /**
     * The therapist's non deleted locations, resolved through the
     * `therapist_profiles` hop (spec 5.4.6). Ordered default first, then by name.
     *
     * @return Collection<int, TherapistLocation>
     */
    public function ownedLocations(int $therapistUserId): Collection;

    /**
     * Non deleted location by id, only if it belongs to the therapist.
     */
    public function findOwnedLocation(int $therapistUserId, int $locationId): ?TherapistLocation;

    /**
     * Settings rows for the therapist, keyed by `therapist_location_id`.
     *
     * @return Collection<int, BookingLocationSettings>
     */
    public function settingsByLocation(int $therapistUserId): Collection;

    public function upsert(int $therapistUserId, int $locationId, bool $offered, int $capacity): BookingLocationSettings;

    /**
     * Creates a row only when none exists. Never touches an existing row.
     */
    public function createIfMissing(int $therapistUserId, int $locationId, bool $offered, int $capacity): void;
}
