<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use libphonenumber\PhoneNumberUtil;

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
     * The clinic phone as people read it: libphonenumber INTERNATIONAL format.
     */
    public function clinicPhoneInternational(User $therapist, ?TherapistLocation $location = null): string
    {
        return BookingPhoneFormatter::international($this->clinicPhone($therapist, $location));
    }

    /**
     * The locations the link offers right now, without looking up their times.
     *
     * @return list<TherapistLocation>
     */
    public function offeredLocationsList(int $therapistId): array
    {
        $settings = $this->locations->settingsByLocation($therapistId);

        return $this->locations->ownedLocations($therapistId)
            ->filter(fn (TherapistLocation $location): bool => (bool) ($settings->get($location->id)?->offered ?? false))
            ->values()
            ->all();
    }

    public function offeredCount(int $therapistId): int
    {
        return count($this->offeredLocationsList($therapistId));
    }

    /**
     * Countries a booking phone may belong to, for the code select on the phone step. The first one is
     * the default.
     *
     * @return list<array{code: string, dial: string, name: string}>
     */
    public function phoneCountries(): array
    {
        $util = PhoneNumberUtil::getInstance();
        $countries = [];

        foreach ((array) config('booking.allowed_country_codes', ['LB']) as $region) {
            $region = strtoupper((string) $region);
            $name = class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$region, app()->getLocale()) : $region;

            $countries[] = [
                'code' => $region,
                'dial' => (string) $util->getCountryCodeForRegion($region),
                'name' => $name !== '' ? $name : $region,
            ];
        }

        return $countries;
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
