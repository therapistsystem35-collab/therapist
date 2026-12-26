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

final class BookingBlockRepository
{
    /**
     * Blocks that have not fully passed (`end_date >= $today`), soonest first.
     * Past blocks stay in the table and are simply not listed (spec 5.2.6).
     *
     * @return Collection<int, BookingBlock>
     */
    public function upcoming(int $therapistUserId, string $today): Collection
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistUserId)
            ->whereDate('end_date', '>=', $today)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): BookingBlock
    {
        return BookingBlock::query()->create($attributes);
    }

    public function findForTherapist(int $therapistUserId, int $blockId): ?BookingBlock
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistUserId)
            ->whereKey($blockId)
            ->first();
    }

    public function delete(BookingBlock $block): void
    {
        $block->delete();
    }

    /**
     * Scheduled appointments of the therapist between two dates (inclusive),
     * optionally at one location. Read only: blocks never touch appointments.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function scheduledAppointmentsBetween(int $therapistUserId, string $startDate, string $endDate, ?int $locationId): Collection
    {
        return AppointmentSchedule::query()
            ->with('patient')
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->when($locationId !== null, fn ($q) => $q->where('therapist_location_id', $locationId))
            ->orderBy('date')
            ->orderBy('time')
            ->get();
    }

    /**
     * Pending booking requests of the therapist between two dates (inclusive),
     * optionally at one location. Read only.
     *
     * @return Collection<int, BookingRequest>
     */
    public function pendingRequestsBetween(int $therapistUserId, string $startDate, string $endDate, ?int $locationId): Collection
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistUserId)
            // Expired but not yet swept: nothing left to warn about or to reject.
            ->where('expires_at', '>', CarbonImmutable::now()->setTimezone((string) config('app.timezone')))
            // A proposed time holds its own day, and no longer the day asked for.
            ->where(fn ($held) => $held
                ->where(fn ($asked) => $asked
                    ->where('status', BookingRequestStatus::Pending->value)
                    ->whereDate('date', '>=', $startDate)
                    ->whereDate('date', '<=', $endDate))
                ->orWhere(fn ($proposed) => $proposed
                    ->where('status', BookingRequestStatus::TimeProposed->value)
                    ->whereDate('proposed_date', '>=', $startDate)
                    ->whereDate('proposed_date', '<=', $endDate)))
            ->when($locationId !== null, fn ($q) => $q->where('therapist_location_id', $locationId))
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();
    }
}
