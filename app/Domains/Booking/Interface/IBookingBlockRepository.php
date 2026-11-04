<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use Illuminate\Support\Collection;

interface IBookingBlockRepository
{
    /**
     * Blocks that have not fully passed (`end_date >= $today`), soonest first.
     * Past blocks stay in the table and are simply not listed (spec 5.2.6).
     *
     * @return Collection<int, BookingBlock>
     */
    public function upcoming(int $therapistUserId, string $today): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): BookingBlock;

    public function findForTherapist(int $therapistUserId, int $blockId): ?BookingBlock;

    public function delete(BookingBlock $block): void;

    /**
     * Scheduled appointments of the therapist between two dates (inclusive),
     * optionally at one location. Read only: blocks never touch appointments.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function scheduledAppointmentsBetween(int $therapistUserId, string $startDate, string $endDate, ?int $locationId): Collection;

    /**
     * Pending booking requests of the therapist between two dates (inclusive),
     * optionally at one location. Read only.
     *
     * @return Collection<int, BookingRequest>
     */
    public function pendingRequestsBetween(int $therapistUserId, string $startDate, string $endDate, ?int $locationId): Collection;
}
