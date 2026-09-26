<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports;

use App\Domains\Analytics\Physio\Exports\Sheets\AppointmentsSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\AppointmentStatusSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\BodyAreasSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\CaseSeveritySheet;
use App\Domains\Analytics\Physio\Exports\Sheets\CasesSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\InactivePatientsSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\SchedulingSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\SummarySheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class AnalyticsExport implements WithMultipleSheets
{
    /**
     * A null metric was not granted by the therapist's plan: its sheet is
     * omitted entirely. Booked vs completed is ungated and always present.
     *
     * @param  array<string, mixed>|null  $statCards
     * @param  array<string, mixed>  $bookedVsCompleted
     * @param  array<string, mixed>|null  $appointmentStatus
     * @param  array<string, mixed>|null  $casesOpenedVsClosed
     * @param  array<string, mixed>|null  $bodyAreas
     * @param  array<string, mixed>|null  $caseSeverity
     * @param  array<string, mixed>|null  $busiestDays
     * @param  array<string, mixed>|null  $peakHours
     * @param  array<string, mixed>|null  $inactivePatients
     */
    public function __construct(
        private readonly ?array $statCards,
        private readonly array $bookedVsCompleted,
        private readonly ?array $appointmentStatus,
        private readonly ?array $casesOpenedVsClosed,
        private readonly ?array $bodyAreas,
        private readonly ?array $caseSeverity,
        private readonly ?array $busiestDays,
        private readonly ?array $peakHours,
        private readonly ?array $inactivePatients,
    ) {}

    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        return array_values(array_filter([
            $this->statCards !== null ? new SummarySheet($this->statCards) : null,
            new AppointmentsSheet($this->bookedVsCompleted),
            $this->appointmentStatus !== null ? new AppointmentStatusSheet($this->appointmentStatus) : null,
            $this->casesOpenedVsClosed !== null ? new CasesSheet($this->casesOpenedVsClosed) : null,
            $this->bodyAreas !== null ? new BodyAreasSheet($this->bodyAreas) : null,
            $this->caseSeverity !== null ? new CaseSeveritySheet($this->caseSeverity) : null,
            $this->busiestDays !== null || $this->peakHours !== null
                ? new SchedulingSheet($this->busiestDays, $this->peakHours)
                : null,
            $this->inactivePatients !== null ? new InactivePatientsSheet($this->inactivePatients) : null,
        ]));
    }
}
