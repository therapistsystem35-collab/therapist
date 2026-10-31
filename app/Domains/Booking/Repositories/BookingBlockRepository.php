<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use Illuminate\Support\Collection;

final class BookingBlockRepository implements IBookingBlockRepository
{
    public function upcoming(int $therapistUserId, string $today): Collection
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistUserId)
            ->whereDate('end_date', '>=', $today)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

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

    public function pendingRequestsBetween(int $therapistUserId, string $startDate, string $endDate, ?int $locationId): Collection
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', BookingRequestStatus::Pending->value)
            ->whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->when($locationId !== null, fn ($q) => $q->where('therapist_location_id', $locationId))
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();
    }
}
