<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;

/**
 * What an appointment currently says, in one short string: "Y-m-d H:i@location", or "cancelled". Kept on
 * the booking request as what a person was last told, so "moved and moved back" compares equal. Null
 * for a visit that took place or was missed: there is nothing left to say about it.
 */
final class BookingKnownState
{
    public const string CANCELLED = 'cancelled';

    /** The therapist has had no email about this booking yet: the first one still to come is a "booked". */
    public const string UNSEEN = 'unseen';

    public static function of(?AppointmentSchedule $appointment): ?string
    {
        if ($appointment === null || $appointment->status === AppointmentStatus::Cancelled) {
            return self::CANCELLED;
        }

        if ($appointment->status !== AppointmentStatus::Scheduled) {
            return null;
        }

        return $appointment->date->toDateString().' '.substr((string) $appointment->time, 0, 5).'@'.(int) $appointment->therapist_location_id;
    }

    /**
     * @return array{date: string, time: string, locationId: ?int}|null
     */
    public static function slot(?string $state): ?array
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})@(\d+)$/', (string) $state, $m) !== 1) {
            return null;
        }

        return ['date' => $m[1], 'time' => $m[2], 'locationId' => (int) $m[3] > 0 ? (int) $m[3] : null];
    }
}
