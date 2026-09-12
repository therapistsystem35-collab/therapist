<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\DTO\TherapistCalendarRangeQueryData;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Database\Eloquent\Collection;

/**
 * Calendar range reads for Physio Appointments / FullCalendar.
 * Presentation mapping (extendedProps) stays on the Page.
 */
final class AppointmentCalendarQueryService
{
    public function __construct(
        private readonly IAppointmentRepository $appointments,
    ) {}

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function forRange(TherapistCalendarRangeQueryData $query): Collection
    {
        return $this->appointments->getForRange(
            therapistId: $query->therapistId,
            start: $query->start,
            end: $query->end,
            status: $query->status,
            patientId: $query->patientId,
            locationType: $query->locationType,
            guestName: $query->guestName,
        );
    }
}
