<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * What the public pages show: the therapist, the offered locations with the next
 * available day, and the clinic phone. Read only. Every location id comes from
 * LocationSettingsRepository, so a location of another therapist never appears
 * (spec 5.4.6, edge 1e).
 */
final class BookingPublicPageService
{
    /** @var list<array{code: string, dial: string, name: string, example: string, flag: string}>|null */
    private ?array $countries = null;

    public function __construct(
        private readonly LocationSettingsRepository $locations,
        private readonly IAvailabilityService $availability,
    ) {}

    /**
     * Offered, non deleted locations, default first. `nextDate` is the first day with a slot for the
     * patient type, or null ("No online times available"); `nextTime` is that day's first start for the
     * same type, so the time shown always fits the session the patient will book.
     *
     * @return list<array{location: TherapistLocation, nextDate: ?string, nextTime: ?string}>
     */
    public function offeredLocations(int $therapistId, BookingPatientType $type): array
    {
        return $this->locationRows($therapistId, [$type])[$type->value];
    }

    /**
     * offeredLocations() for every patient type, keyed by type value: the landing page, before the
     * patient picks one, shows each choice with its own next time. Each location is read once for all
     * types, since only the session length and start spacing differ between them.
     *
     * @return array<string, list<array{location: TherapistLocation, nextDate: ?string, nextTime: ?string}>>
     */
    public function offeredLocationsByType(int $therapistId): array
    {
        return $this->locationRows($therapistId, BookingPatientType::cases());
    }

    /**
     * @param  list<BookingPatientType>  $types
     * @return array<string, list<array{location: TherapistLocation, nextDate: ?string, nextTime: ?string}>>
     */
    private function locationRows(int $therapistId, array $types): array
    {
        $settings = $this->locations->settingsByLocation($therapistId);
        $rows = [];

        foreach ($types as $type) {
            $rows[$type->value] = [];
        }

        foreach ($this->locations->ownedLocations($therapistId) as $location) {
            if (! ($settings->get($location->id)?->offered ?? false)) {
                continue;
            }

            $first = $this->availability->firstSlotByType($therapistId, (int) $location->id, $types);

            foreach ($types as $type) {
                $slot = $first[$type->value] ?? null;

                $rows[$type->value][] = [
                    'location' => $location,
                    'nextDate' => $slot?->date,
                    'nextTime' => $slot?->startTime,
                ];
            }
        }

        return $rows;
    }

    /**
     * The earliest free time across the offered locations: the landing page's "Next available" line.
     * Null when nothing is free in the horizon.
     *
     * @param  list<array{location: TherapistLocation, nextDate: ?string, nextTime: ?string}>  $locations  from offeredLocations()
     * @return array{date: string, time: string, location: TherapistLocation}|null
     */
    public function nextAvailable(array $locations): ?array
    {
        $best = collect($locations)
            ->filter(fn (array $row): bool => $row['nextDate'] !== null && $row['nextTime'] !== null)
            ->sortBy(fn (array $row): string => $row['nextDate'].' '.$row['nextTime'])
            ->first();

        return $best !== null ? ['date' => $best['nextDate'], 'time' => $best['nextTime'], 'location' => $best['location']] : null;
    }

    /**
     * The landing page, before the patient picks a type (spec 5.7.4): the earliest free time across the
     * offered locations for each type, each at that type's own session length, so a choice never shows
     * a time it cannot book. The line above the choices keeps the earliest of them. A type in $closed
     * (the new patient path while the link is paused) shows no time and does not count for that line.
     *
     * @param  list<BookingPatientType>  $closed
     * @return array{locations: int, soonest: array{date: string, time: string, location: TherapistLocation}|null, byType: array<string, array{date: string, time: string, location: TherapistLocation}|null>}
     */
    public function landingNextAvailable(int $therapistId, array $closed = []): array
    {
        $rows = $this->offeredLocationsByType($therapistId);
        $byType = [];
        $open = [];

        foreach (BookingPatientType::cases() as $type) {
            $isClosed = in_array($type, $closed, true);
            $byType[$type->value] = $isClosed ? null : $this->nextAvailable($rows[$type->value]);

            if (! $isClosed) {
                $open = [...$open, ...$rows[$type->value]];
            }
        }

        return [
            // Every type lists the same offered locations.
            'locations' => count($rows[BookingPatientType::New->value]),
            'soonest' => $this->nextAvailable($open),
            'byType' => $byType,
        ];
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
     * Who a patient may call when the link cannot take bookings: each saved location's own phone, else the
     * therapist's profile phone, shown in international format. One entry (no name) when every location
     * gives the same number or there is no location; one named entry per location when the numbers differ.
     * Empty when no phone exists at all.
     *
     * @return list<array{name: string|null, phone: string}>
     */
    public function closedContacts(User $therapist): array
    {
        $profile = $this->clinicPhoneInternational($therapist);
        $entries = [];

        foreach ($this->locations->ownedLocations((int) $therapist->id) as $location) {
            $phone = $this->clinicPhoneInternational($therapist, $location);

            if ($phone !== '') {
                $entries[] = ['name' => (string) $location->name, 'phone' => $phone];
            }
        }

        $distinct = array_values(array_unique(array_column($entries, 'phone')));

        if (count($distinct) > 1) {
            return $entries;
        }

        $phone = $distinct[0] ?? $profile;

        return $phone !== '' ? [['name' => null, 'phone' => $phone]] : [];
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
     * Countries a booking phone may belong to, for the country select on the phone step: the same list and
     * flags as the clinic's own phone fields (PhoneCountryHelper, config/phone_countries.php), narrowed by
     * booking.allowed_country_codes ('*' keeps them all). The default country comes first, the rest by name
     * in the page language. `example` is a mobile number of that country written the national way, for the
     * field's placeholder.
     *
     * @return list<array{code: string, dial: string, name: string, example: string, flag: string}>
     */
    public function phoneCountries(): array
    {
        if ($this->countries !== null) {
            return $this->countries;
        }

        $util = PhoneNumberUtil::getInstance();
        $allowed = config('booking.allowed_country_codes', ['LB']);
        $allowed = $allowed === '*' ? null : array_map('strtoupper', (array) $allowed);
        $default = strtoupper((string) config('booking.default_country', PhoneCountryHelper::DEFAULT_ISO));
        $locale = app()->getLocale();
        $countries = [];

        foreach (PhoneCountryHelper::options() as $option) {
            $region = $option['iso'];

            if ($allowed !== null && ! in_array($region, $allowed, true)) {
                continue;
            }

            $name = class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$region, $locale) : '';
            $example = $util->getExampleNumberForType($region, PhoneNumberType::MOBILE);

            $countries[] = [
                'code' => $region,
                'dial' => $option['dial'],
                'name' => $name !== '' && $name !== $region ? $name : $option['name'],
                'example' => $example !== null ? $util->format($example, PhoneNumberFormat::NATIONAL) : '',
                'flag' => $option['flag'],
            ];
        }

        $collator = class_exists(\Collator::class) ? new \Collator($locale) : null;
        usort($countries, function (array $a, array $b) use ($default, $collator): int {
            if (($a['code'] === $default) !== ($b['code'] === $default)) {
                return $a['code'] === $default ? -1 : 1;
            }

            return (int) ($collator?->compare($a['name'], $b['name']) ?: strcmp($a['name'], $b['name']));
        });

        return $this->countries = $countries;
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
