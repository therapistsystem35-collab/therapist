<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * What the public pages show: the therapist, the offered locations with the next
 * available day, and the clinic phone. Read only. Every location id comes from
 * ILocationSettingsRepository, so a location of another therapist never appears
 * (spec 5.4.6, edge 1e).
 */
final class BookingPublicPageService
{
    /** @var list<array{code: string, dial: string, name: string, example: string, flag: string}>|null */
    private ?array $countries = null;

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

    /**
     * The earliest free time across the offered locations for a first visit, the longer session: the
     * landing page's "Next available" line. Null when nothing is free in the horizon.
     *
     * @param  list<array{location: TherapistLocation, nextDate: ?string}>  $locations  from offeredLocations()
     * @return array{date: CarbonImmutable, time: string, location: TherapistLocation}|null
     */
    public function nextAvailable(int $therapistId, array $locations): ?array
    {
        $best = null;

        foreach ($locations as $row) {
            if ($row['nextDate'] === null) {
                continue;
            }

            $slot = $this->availability->slotsForDate(new SlotQueryData($therapistId, (int) $row['location']->id, $row['nextDate'], BookingPatientType::New))[0] ?? null;

            if ($slot === null) {
                continue;
            }

            $key = $row['nextDate'].' '.$slot->startTime;

            if ($best === null || $key < $best['key']) {
                $best = ['key' => $key, 'date' => CarbonImmutable::parse($row['nextDate']), 'time' => $slot->startTime, 'location' => $row['location']];
            }
        }

        if ($best === null) {
            return null;
        }

        unset($best['key']);

        return $best;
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
