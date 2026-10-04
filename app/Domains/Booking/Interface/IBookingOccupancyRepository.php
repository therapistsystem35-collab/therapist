<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything that can occupy a therapist's time, for a date range, in one
 * query each. Read only.
 */
interface IBookingOccupancyRepository
{
    /**
     * Blocks touching [$fromDate, $toDate] that apply to this location or to
     * all locations.
     *
     * @return Collection<int, BookingBlock>
     */
    public function blocksBetween(int $therapistId, int $locationId, string $fromDate, string $toDate): Collection;

    /**
     * Scheduled and completed appointments of the therapist, at every location
     * and private, dated within [$fromDate, $toDate]. Cancelled and missed never
     * occupy anything (spec 6.1).
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function occupyingAppointmentsBetween(int $therapistId, string $fromDate, string $toDate): Collection;

    /**
     * Active holds: pending requests whose phone passed a code (phone_verified),
     * whose expires_at is after $now, dated within [$fromDate, $toDate], at every
     * location, minus $excludeRequestId. Unverified pending requests never hold
     * (spec 6.1 items 7 to 9).
     *
     * @return Collection<int, BookingRequest>
     */
    public function activeHoldsBetween(int $therapistId, string $fromDate, string $toDate, CarbonImmutable $now, ?int $excludeRequestId): Collection;
}
