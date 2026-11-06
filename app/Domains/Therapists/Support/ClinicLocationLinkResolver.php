<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Therapists\Models\TherapistLocation;

/**
 * The one place that decides which map link patients receive for a clinic
 * location. Every patient-facing surface goes through here.
 */
final class ClinicLocationLinkResolver
{
    public const FALLBACK_LOCATION_LINE = 'Clinic location';

    private const COORDINATE_URL_TEMPLATE = 'https://www.google.com/maps/search/?api=1&query=%s,%s';

    /**
     * Stored link, else a URL generated from the coordinates, else null.
     */
    public function patientFacingUrl(?TherapistLocation $location): ?string
    {
        if ($location === null) {
            return null;
        }

        // Precedence is deliberate and is not an ordering accident.
        // A pasted link wins over captured coordinates because a therapist who
        // pastes one has almost always pasted their Google Business listing,
        // which carries the clinic name, hours and photos. A coordinate pair
        // carries a dot on a map and nothing else. Coordinates are the
        // fallback, used only when no link is stored.
        $storedLink = trim((string) ($location->maps_url ?? ''));

        if ($storedLink !== '') {
            return $storedLink;
        }

        return self::coordinateUrl($location->latitude, $location->longitude);
    }

    /**
     * The clinic reminder location line: address and link, either alone,
     * or the generic fallback when neither exists.
     */
    public function reminderLocationLine(?TherapistLocation $location): string
    {
        if ($location === null) {
            return self::FALLBACK_LOCATION_LINE;
        }

        $address = trim((string) ($location->address ?? ''));
        $url = $this->patientFacingUrl($location) ?? '';

        if ($address !== '' && $url !== '') {
            return $address.' — '.$url;
        }

        if ($url !== '') {
            return $url;
        }

        return $address !== '' ? $address : self::FALLBACK_LOCATION_LINE;
    }

    /**
     * Generated at render time and never stored. The api=1 search form is the
     * documented cross-platform URL and deep links into the native Maps app on
     * iOS and Android.
     */
    public static function coordinateUrl(mixed $latitude, mixed $longitude): ?string
    {
        $lat = trim((string) ($latitude ?? ''));
        $lng = trim((string) ($longitude ?? ''));

        if ($lat === '' || $lng === '' || ! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        return sprintf(self::COORDINATE_URL_TEMPLATE, self::compact($lat), self::compact($lng));
    }

    /**
     * decimal:7 casts pad with trailing zeros ("33.8938000"); drop them so the
     * patient-facing URL stays short.
     */
    private static function compact(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }

        return rtrim(rtrim($value, '0'), '.');
    }
}
