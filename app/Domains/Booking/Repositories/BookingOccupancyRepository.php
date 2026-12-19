<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything that can occupy a therapist's time, for a date range, in one
 * query each. Read only.
 */
final class BookingOccupancyRepository
{
    /**
     * Blocks touching [$fromDate, $toDate] that apply to this location or to
     * all locations.
     *
     * @return Collection<int, BookingBlock>
     */
    public function blocksBetween(int $therapistId, int $locationId, string $fromDate, string $toDate): Collection
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistId)
            ->where(fn ($q) => $q->whereNull('therapist_location_id')->orWhere('therapist_location_id', $locationId))
            ->whereDate('start_date', '<=', $toDate)
            ->whereDate('end_date', '>=', $fromDate)
            ->get();
    }

    /**
     * Scheduled and completed appointments of the therapist, at every location
     * and private, dated within [$fromDate, $toDate]. Cancelled and missed never
     * occupy anything (spec 6.1).
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function occupyingAppointmentsBetween(int $therapistId, string $fromDate, string $toDate): Collection
    {
        return AppointmentSchedule::query()
            ->select(['id', 'therapist_id', 'date', 'time', 'duration', 'status', 'source', 'location_type', 'therapist_location_id'])
            ->where('therapist_id', $therapistId)
            ->whereIn('status', [AppointmentStatus::Scheduled->value, AppointmentStatus::Completed->value])
            ->whereDate('date', '>=', $fromDate)
            ->whereDate('date', '<=', $toDate)
            ->get();
    }

    /**
     * Active holds: pending requests whose phone passed a code (phone_verified),
     * whose expires_at is after $now, dated within [$fromDate, $toDate], at every
     * location, minus $excludeRequestId. Unverified pending requests never hold
     * (spec 6.1 items 7 to 9). A request with a proposed time holds that time instead,
     * verified or not (the therapist chose it); its `date` and `start_time` are
     * returned as the proposed ones.
     *
     * @return Collection<int, BookingRequest>
     */
    public function activeHoldsBetween(int $therapistId, string $fromDate, string $toDate, CarbonImmutable $now, ?int $excludeRequestId): Collection
    {
        // Selected columns only: the encrypted identity fields are never needed here.
        return BookingRequest::query()
            ->select(['id', 'therapist_id', 'therapist_location_id', 'date', 'start_time', 'proposed_date', 'proposed_start_time', 'duration_min', 'status', 'expires_at'])
            ->where('therapist_id', $therapistId)
            // expires_at is a naive timestamp stored in the app zone, so compare in that zone.
            ->where('expires_at', '>', $now->setTimezone((string) config('app.timezone')))
            ->where(fn ($held) => $held
                // Only a phone that passed a code holds a place (spec 6.1, decision 1). OTP off: nothing does.
                ->where(fn ($asked) => $asked
                    ->where('status', BookingRequestStatus::Pending->value)
                    ->where('phone_verified', true)
                    ->whereDate('date', '>=', $fromDate)
                    ->whereDate('date', '<=', $toDate))
                ->orWhere(fn ($proposed) => $proposed
                    ->where('status', BookingRequestStatus::TimeProposed->value)
                    ->whereDate('proposed_date', '>=', $fromDate)
                    ->whereDate('proposed_date', '<=', $toDate)))
            ->when($excludeRequestId !== null, fn ($q) => $q->whereKeyNot($excludeRequestId))
            ->get()
            ->each(function (BookingRequest $hold): void {
                if ($hold->status === BookingRequestStatus::TimeProposed) {
                    $hold->date = $hold->proposed_date;
                    $hold->start_time = $hold->proposed_start_time;
                }
            });
    }
}
