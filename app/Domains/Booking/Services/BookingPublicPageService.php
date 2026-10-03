<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

/**
 * What the public pages show: the therapist, the offered locations with the next
 * available day, and the clinic phone. Read only. Every location id comes from
 * ILocationSettingsRepository, so a location of another therapist never appears
 * (spec 5.4.6, edge 1e).
 */
final class BookingPublicPageService
{
    public function __construct(
        private readonly ILocationSettingsRepository $locations,
        private readonly IAvailabilityService $availability,
    ) {}

    /**
     * Offered, non deleted locations, default first. `nextDate` is the first day with a slot
     * for the patient type, or null ("No online times available").
     *
     * @return list<array{location: TherapistLocation, nextDate: ?string}>
     */
    public function offeredLocations(int $therapistId, BookingPatientType $type): array
    {
        $settings = $this->locations->settingsByLocation($therapistId);
        $rows = [];

        foreach ($this->locations->ownedLocations($therapistId) as $location) {
            if (! ($settings->get($location->id)?->offered ?? false)) {
                continue;
            }

            $rows[] = [
                'location' => $location,
                'nextDate' => $this->availability->nextAvailableDate($therapistId, (int) $location->id, $type),
            ];
        }

        return $rows;
    }

    public function offeredLocation(int $therapistId, ?int $locationId): ?TherapistLocation
    {
        if ($locationId === null) {
            return null;
        }

        $location = $this->locations->findOwnedLocation($therapistId, $locationId);

        return $location !== null && ($this->locations->settingsByLocation($therapistId)->get($location->id)?->offered ?? false)
            ? $location
            : null;
    }

    /**
     * Phone the patient is told to call: the location's own, else the therapist's.
     */
    public function clinicPhone(User $therapist, ?TherapistLocation $location = null): string
    {
        $phone = trim((string) ($location?->phone ?? ''));

        return $phone !== '' ? $phone : trim((string) $therapist->phone);
    }

    /**
     * "Get directions" target: the saved map link, else a map search for the address.
     */
    public function directionsUrl(TherapistLocation $location): ?string
    {
        $url = trim((string) $location->maps_url);

        if ($url !== '' && preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        $address = trim((string) $location->address);

        return $address !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address) : null;
    }
}
