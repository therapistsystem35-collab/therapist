<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingOccupancyRepository;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class BookingOccupancyRepository implements IBookingOccupancyRepository
{
    public function blocksBetween(int $therapistId, int $locationId, string $fromDate, string $toDate): Collection
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistId)
            ->where(fn ($q) => $q->whereNull('therapist_location_id')->orWhere('therapist_location_id', $locationId))
            ->whereDate('start_date', '<=', $toDate)
            ->whereDate('end_date', '>=', $fromDate)
            ->get();
    }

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

    public function activeHoldsBetween(int $therapistId, string $fromDate, string $toDate, CarbonImmutable $now, ?int $excludeRequestId): Collection
    {
        // Selected columns only: the encrypted identity fields are never needed here.
        return BookingRequest::query()
            ->select(['id', 'therapist_id', 'therapist_location_id', 'date', 'start_time', 'duration_min', 'status', 'expires_at'])
            ->where('therapist_id', $therapistId)
            ->where('status', BookingRequestStatus::Pending->value)
            // Only a phone that passed a code holds a place (spec 6.1, decision 1). OTP off: nothing does.
            ->where('phone_verified', true)
            // expires_at is a naive timestamp stored in the app zone, so compare in that zone.
            ->where('expires_at', '>', $now->setTimezone((string) config('app.timezone')))
            ->whereDate('date', '>=', $fromDate)
            ->whereDate('date', '<=', $toDate)
            ->when($excludeRequestId !== null, fn ($q) => $q->whereKeyNot($excludeRequestId))
            ->get();
    }
}
