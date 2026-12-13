<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Collection;

final class LocationSettingsRepository
{
    /**
     * The therapist's non deleted locations, resolved through the
     * `therapist_profiles` hop (spec 5.4.6). Ordered default first, then by name.
     *
     * @return Collection<int, TherapistLocation>
     */
    public function ownedLocations(int $therapistUserId): Collection
    {
        $profileId = $this->profileId($therapistUserId);

        if ($profileId === null) {
            return collect();
        }

        // SoftDeletes global scope excludes deleted locations.
        return TherapistLocation::query()
            ->where('therapist_profile_id', $profileId)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Non deleted location by id, only if it belongs to the therapist.
     */
    public function findOwnedLocation(int $therapistUserId, int $locationId): ?TherapistLocation
    {
        $profileId = $this->profileId($therapistUserId);

        if ($profileId === null) {
            return null;
        }

        return TherapistLocation::query()
            ->where('therapist_profile_id', $profileId)
            ->whereKey($locationId)
            ->first();
    }

    /**
     * Settings rows for the therapist, keyed by `therapist_location_id`.
     *
     * @return Collection<int, BookingLocationSettings>
     */
    public function settingsByLocation(int $therapistUserId): Collection
    {
        return BookingLocationSettings::query()
            ->where('therapist_id', $therapistUserId)
            ->get()
            ->keyBy('therapist_location_id');
    }

    /**
     * @param  array<string, int|null>  $overrides  the location's own values; a key left out keeps what is saved
     */
    public function upsert(int $therapistUserId, int $locationId, bool $offered, int $capacity, array $overrides = []): BookingLocationSettings
    {
        return BookingLocationSettings::query()->updateOrCreate(
            ['therapist_id' => $therapistUserId, 'therapist_location_id' => $locationId],
            [...$overrides, 'offered' => $offered, 'capacity' => $capacity],
        );
    }

    /**
     * Creates a row only when none exists. Never touches an existing row.
     */
    public function createIfMissing(int $therapistUserId, int $locationId, bool $offered, int $capacity): void
    {
        BookingLocationSettings::query()->firstOrCreate(
            ['therapist_id' => $therapistUserId, 'therapist_location_id' => $locationId],
            ['offered' => $offered, 'capacity' => $capacity],
        );
    }

    private function profileId(int $therapistUserId): ?int
    {
        $id = TherapistProfile::query()->where('user_id', $therapistUserId)->value('id');

        return $id === null ? null : (int) $id;
    }
}
