<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Practice-zone helpers: the therapist's current setting vs a frozen
 * appointment zone, plus display labels that resolve DST at a real instant.
 */
final class TherapistTimezone
{
    public const string DEFAULT = 'Asia/Beirut';

    /**
     * Legacy short labels for appointment display where a curated name exists.
     *
     * @var array<string, array{city: string, country: string, label: string}>
     */
    private const array ZONES = [
        'Asia/Beirut' => ['city' => 'Beirut', 'country' => 'Lebanon', 'label' => 'Beirut Time'],
        'Asia/Amman' => ['city' => 'Amman', 'country' => 'Jordan', 'label' => 'Jordan Time'],
        'Asia/Damascus' => ['city' => 'Damascus', 'country' => 'Syria', 'label' => 'Syria Time'],
        'Asia/Baghdad' => ['city' => 'Baghdad', 'country' => 'Iraq', 'label' => 'Arabia Time'],
        'Asia/Riyadh' => ['city' => 'Riyadh', 'country' => 'Saudi Arabia', 'label' => 'Arabia Time'],
        'Asia/Kuwait' => ['city' => 'Kuwait City', 'country' => 'Kuwait', 'label' => 'Arabia Time'],
        'Asia/Qatar' => ['city' => 'Doha', 'country' => 'Qatar', 'label' => 'Arabia Time'],
        'Asia/Bahrain' => ['city' => 'Manama', 'country' => 'Bahrain', 'label' => 'Arabia Time'],
        'Asia/Dubai' => ['city' => 'Dubai', 'country' => 'United Arab Emirates', 'label' => 'Gulf Time'],
        'Africa/Cairo' => ['city' => 'Cairo', 'country' => 'Egypt', 'label' => 'Egypt Time'],
        'Africa/Casablanca' => ['city' => 'Casablanca', 'country' => 'Morocco', 'label' => 'Morocco Time'],
        'Europe/Istanbul' => ['city' => 'Istanbul', 'country' => 'Türkiye', 'label' => 'Türkiye Time'],
        'Europe/Athens' => ['city' => 'Athens', 'country' => 'Greece', 'label' => 'Eastern European Time'],
        'Europe/Berlin' => ['city' => 'Berlin', 'country' => 'Germany', 'label' => 'Central European Time'],
        'Europe/Paris' => ['city' => 'Paris', 'country' => 'France', 'label' => 'Central European Time'],
        'Europe/Rome' => ['city' => 'Rome', 'country' => 'Italy', 'label' => 'Central European Time'],
        'Europe/Madrid' => ['city' => 'Madrid', 'country' => 'Spain', 'label' => 'Central European Time'],
        'Europe/Amsterdam' => ['city' => 'Amsterdam', 'country' => 'Netherlands', 'label' => 'Central European Time'],
        'Europe/London' => ['city' => 'London', 'country' => 'United Kingdom', 'label' => 'UK Time'],
        'America/Toronto' => ['city' => 'Toronto', 'country' => 'Canada', 'label' => 'Eastern Time'],
        'America/Vancouver' => ['city' => 'Vancouver', 'country' => 'Canada', 'label' => 'Pacific Time'],
        'America/New_York' => ['city' => 'New York', 'country' => 'United States', 'label' => 'Eastern Time'],
        'America/Chicago' => ['city' => 'Chicago', 'country' => 'United States', 'label' => 'Central Time'],
        'America/Denver' => ['city' => 'Denver', 'country' => 'United States', 'label' => 'Mountain Time'],
        'America/Los_Angeles' => ['city' => 'Los Angeles', 'country' => 'United States', 'label' => 'Pacific Time'],
    ];

    /**
     * @var array<string, string>
     */
    private const array CITY_ALIASES = [
        'Asia/Kuwait' => 'Kuwait City',
        'Asia/Qatar' => 'Doha',
        'Asia/Bahrain' => 'Manama',
        'Asia/Singapore' => 'Singapore',
        'Asia/Hong_Kong' => 'Hong Kong',
        'Asia/Macau' => 'Macau',
        'Europe/Luxembourg' => 'Luxembourg',
        'Pacific/Honolulu' => 'Honolulu',
    ];

    /** @var list<string>|null */
    private static ?array $identifierCache = null;

    public static function current(TherapistProfile $profile): string
    {
        $timezone = trim((string) ($profile->timezone ?? ''));

        return $timezone !== '' ? $timezone : self::DEFAULT;
    }

    public static function label(string $ianaZone): string
    {
        return self::ZONES[$ianaZone]['label'] ?? self::city($ianaZone);
    }

    public static function city(string $ianaZone): string
    {
        if (isset(self::CITY_ALIASES[$ianaZone])) {
            return self::CITY_ALIASES[$ianaZone];
        }

        $parts = explode('/', $ianaZone);
        $tail = (string) end($parts);

        return str_replace('_', ' ', $tail);
    }

    public static function abbreviation(string $ianaZone, DateTimeInterface $atInstant): string
    {
        try {
            $zone = new DateTimeZone($ianaZone);
        } catch (Throwable) {
            $zone = new DateTimeZone(self::DEFAULT);
        }

        $at = DateTimeImmutable::createFromInterface($atInstant)->setTimezone($zone);

        return $at->format('T');
    }

    /**
     * @return list<string>
     */
    public static function identifiers(): array
    {
        if (self::$identifierCache !== null) {
            return self::$identifierCache;
        }

        $ids = [];

        foreach (timezone_identifiers_list() as $iana) {
            if (! self::isPickerZone($iana)) {
                continue;
            }

            $ids[] = $iana;
        }

        self::$identifierCache = $ids;

        return $ids;
    }

    public static function isSupported(string $ianaZone): bool
    {
        return in_array($ianaZone, self::identifiers(), true);
    }

    /**
     * Settings dropdown: "Beirut, Lebanon (GMT+3)" keyed by IANA id.
     *
     * @return array<string, string>
     */
    public static function pickerOptions(?DateTimeInterface $at = null): array
    {
        $at ??= Carbon::now(self::DEFAULT);
        $options = [];

        foreach (self::comboboxOptions($at) as $row) {
            $options[$row['id']] = $row['label'];
        }

        return $options;
    }

    /**
     * Searchable select payload for the Settings practice time zone picker.
     *
     * @return list<array{id: string, label: string, name: string, meta: string, iso: string, flag: string, searchText: string}>
     */
    public static function comboboxOptions(?DateTimeInterface $at = null): array
    {
        $at ??= Carbon::now(self::DEFAULT);
        $rows = [];

        foreach (self::identifiers() as $iana) {
            $city = self::city($iana);
            $country = self::countryName($iana);
            $offset = self::gmtOffset($iana, $at);
            $label = $country !== ''
                ? $city.', '.$country.' ('.$offset.')'
                : $city.' ('.$offset.')';
            $iso = self::countryCode($iana);
            $searchText = strtolower(implode(' ', array_filter([
                $label,
                $iana,
                str_replace('_', ' ', $iana),
                $city,
                $country,
                $offset,
            ])));

            $rows[] = [
                'id' => $iana,
                'label' => $label,
                'name' => $country !== '' ? $city.', '.$country : $city,
                'meta' => $offset,
                'iso' => $iso,
                'flag' => $iso !== '' ? PhoneCountryHelper::flagImageUrl($iso) : '',
                'searchText' => $searchText,
            ];
        }

        usort($rows, static function (array $left, array $right): int {
            $countryCmp = strcasecmp($left['name'], $right['name']);

            return $countryCmp !== 0 ? $countryCmp : strcasecmp($left['label'], $right['label']);
        });

        return $rows;
    }

    public static function instantFor(AppointmentSchedule $appointment): Carbon
    {
        $zone = trim((string) ($appointment->timezone ?? '')) !== ''
            ? (string) $appointment->timezone
            : self::DEFAULT;

        $date = $appointment->date instanceof DateTimeInterface
            ? $appointment->date->format('Y-m-d')
            : (string) $appointment->date;

        return Carbon::parse($date.' '.substr((string) $appointment->time, 0, 8), $zone);
    }

    public static function formatTime(AppointmentSchedule $appointment): string
    {
        $clock = Carbon::parse(substr((string) $appointment->time, 0, 5))->format('g:i A');
        $abbrev = self::abbreviationForAppointment($appointment);

        return $abbrev !== '' ? $clock.' '.$abbrev : $clock;
    }

    public static function formatClock24(AppointmentSchedule $appointment): string
    {
        $clock = substr((string) $appointment->time, 0, 5);
        $abbrev = self::abbreviationForAppointment($appointment);

        return $abbrev !== '' ? $clock.' '.$abbrev : $clock;
    }

    public static function formatTimeRange(AppointmentSchedule $appointment): string
    {
        $start = Carbon::parse(substr((string) $appointment->time, 0, 5));
        $end = $start->copy()->addMinutes(max(1, (int) $appointment->duration));
        $abbrev = self::abbreviationForAppointment($appointment);
        $range = $start->format('H:i').'–'.$end->format('H:i');

        return $abbrev !== '' ? $range.' '.$abbrev : $range;
    }

    public static function caption(AppointmentSchedule $appointment): string
    {
        $zone = trim((string) ($appointment->timezone ?? '')) !== ''
            ? (string) $appointment->timezone
            : self::DEFAULT;
        $abbrev = self::abbreviationForAppointment($appointment);

        return self::label($zone).' ('.$abbrev.')';
    }

    public static function abbreviationForAppointment(AppointmentSchedule $appointment): string
    {
        $zone = trim((string) ($appointment->timezone ?? '')) !== ''
            ? (string) $appointment->timezone
            : self::DEFAULT;

        return self::abbreviation($zone, self::instantFor($appointment));
    }

    private static function isPickerZone(string $iana): bool
    {
        if ($iana === 'UTC' || str_starts_with($iana, 'Etc/') || str_starts_with($iana, 'Antarctica/')) {
            return false;
        }

        return true;
    }

    private static function countryCode(string $ianaZone): string
    {
        try {
            $location = (new DateTimeZone($ianaZone))->getLocation();
        } catch (Throwable) {
            return '';
        }

        if (! is_array($location)) {
            return '';
        }

        $iso = strtoupper((string) ($location['country_code'] ?? ''));

        if ($iso === '' || $iso === '??') {
            return '';
        }

        return $iso;
    }

    private static function countryName(string $ianaZone): string
    {
        $iso = self::countryCode($ianaZone);

        if ($iso === '') {
            return '';
        }

        $name = config('phone_countries.'.$iso.'.name');

        return is_string($name) && $name !== '' ? $name : $iso;
    }

    private static function gmtOffset(string $ianaZone, DateTimeInterface $at): string
    {
        try {
            $zone = new DateTimeZone($ianaZone);
        } catch (Throwable) {
            return 'GMT';
        }

        $seconds = $zone->getOffset(DateTimeImmutable::createFromInterface($at));
        $sign = $seconds >= 0 ? '+' : '-';
        $abs = abs($seconds);
        $hours = intdiv($abs, 3600);
        $minutes = intdiv($abs % 3600, 60);

        if ($minutes === 0) {
            return 'GMT'.$sign.$hours;
        }

        return 'GMT'.$sign.$hours.':'.str_pad((string) $minutes, 2, '0', STR_PAD_LEFT);
    }
}
