<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\AppointmentLocationType;

/**
 * Pure booking UI algorithms shared by calendar and patient-chain hosts.
 *
 * No Auth / Request / Livewire — hosts pass primitives and write their own props.
 */
final class AppointmentBookingComposer
{
    /**
     * @return array{hour: string, minute: string, period: string}
     */
    public static function normalizeAmPmFields(string $hour, string $minute, string $period): array
    {
        $hourRaw = preg_replace('/\D/', '', $hour) ?? '';
        $minuteRaw = preg_replace('/\D/', '', $minute) ?? '';

        $hourInt = $hourRaw === '' ? 9 : (int) $hourRaw;
        $minuteInt = $minuteRaw === '' ? 0 : (int) $minuteRaw;

        return [
            'hour' => (string) max(1, min(12, $hourInt)),
            'minute' => str_pad((string) max(0, min(59, $minuteInt)), 2, '0', STR_PAD_LEFT),
            // Period is not coerced here — hosts validate AM/PM; composeTime24
            // treats unrecognized periods as AM for the 24-hour clock only.
            'period' => $period,
        ];
    }

    /**
     * UI period toggle: only PM stays PM; everything else becomes AM.
     */
    public static function normalizePeriod(string $period): string
    {
        return strtoupper(trim($period)) === 'PM' ? 'PM' : 'AM';
    }

    public static function composeTime24(string $hour, string $minute, string $period): string
    {
        $fields = self::normalizeAmPmFields($hour, $minute, $period);

        $hourInt = (int) $fields['hour'];
        $minuteInt = (int) $fields['minute'];
        $normalizedPeriod = self::normalizePeriod($period);

        $hour24 = $hourInt % 12;

        if ($normalizedPeriod === 'PM') {
            $hour24 += 12;
        }

        return sprintf('%02d:%02d', $hour24, $minuteInt);
    }

    /**
     * @return array{hour: string, minute: string, period: 'AM'|'PM', time24: string}
     */
    public static function fieldsFromTime24(string $time24): array
    {
        $parts = explode(':', substr($time24, 0, 5));
        $hour = isset($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) ? (int) $parts[1] : 0;

        $period = $hour >= 12 ? 'PM' : 'AM';
        $hour12 = $hour % 12;

        if ($hour12 === 0) {
            $hour12 = 12;
        }

        $hourStr = (string) $hour12;
        $minuteStr = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);

        return [
            'hour' => $hourStr,
            'minute' => $minuteStr,
            'period' => $period,
            'time24' => self::composeTime24($hourStr, $minuteStr, $period),
        ];
    }

    /**
     * Booking UI default: flagged default, else first location, else empty.
     *
     * @param  iterable<object{id: mixed, is_default?: bool}|array{id: mixed, is_default?: bool}>  $locations
     */
    public static function defaultLocationId(iterable $locations): string
    {
        $list = [];

        foreach ($locations as $location) {
            $list[] = $location;
        }

        $default = null;

        foreach ($list as $location) {
            $isDefault = is_array($location)
                ? (bool) ($location['is_default'] ?? false)
                : (bool) ($location->is_default ?? false);

            if ($isDefault) {
                $default = $location;
                break;
            }
        }

        $default ??= $list[0] ?? null;

        if ($default === null) {
            return '';
        }

        $id = is_array($default) ? ($default['id'] ?? null) : ($default->id ?? null);

        return $id !== null ? (string) $id : '';
    }

    /**
     * Save-time location recompute: private clears id; single clinic forces that id.
     *
     * @param  iterable<object{id: mixed}|array{id: mixed}>  $locations
     */
    public static function resolveLocationIdForSave(
        string $locationTypeValue,
        string $currentLocationId,
        iterable $locations,
    ): string {
        if ($locationTypeValue === AppointmentLocationType::Private->value) {
            return '';
        }

        $list = [];

        foreach ($locations as $location) {
            $list[] = $location;
        }

        if (count($list) === 1) {
            $only = $list[0];
            $id = is_array($only) ? ($only['id'] ?? null) : ($only->id ?? null);

            return $id !== null ? (string) $id : '';
        }

        return $currentLocationId;
    }

    /**
     * @param  bool  $remindersWillSend  from AppointmentReminderEligibility — the
     *                                   reminder is what needs the clinic address
     */
    public static function clinicLocationSelectionRequired(?int $userId, bool $remindersWillSend): bool
    {
        return $userId !== null && $remindersWillSend;
    }

    /**
     * @return list<string>
     */
    public static function durationPresetValues(): array
    {
        return ['30', '45', '60', '90'];
    }

    /**
     * @return array<string, string>
     */
    public static function durationPresetLabels(): array
    {
        return [
            '30' => '30 min',
            '45' => '45 min',
            '60' => '60 min',
            '90' => '90 min',
        ];
    }

    /**
     * @return list<string>
     */
    public static function timeHourOptions(): array
    {
        return array_map(
            static fn (int $hour): string => (string) $hour,
            range(1, 12),
        );
    }

    /**
     * @return list<string>
     */
    public static function timeMinuteOptions(): array
    {
        return array_map(
            static fn (int $minute): string => str_pad((string) $minute, 2, '0', STR_PAD_LEFT),
            range(0, 59),
        );
    }

    /**
     * @return list<string>
     */
    public static function timePeriodOptions(): array
    {
        return ['AM', 'PM'];
    }
}
