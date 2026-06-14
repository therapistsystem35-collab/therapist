<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Exports;

use App\Domains\Analytics\Exports\Sheets\AppointmentStatusSheet;
use App\Domains\Analytics\Exports\Sheets\AppointmentsSheet;
use App\Domains\Analytics\Exports\Sheets\BodyAreasSheet;
use App\Domains\Analytics\Exports\Sheets\CaseSeveritySheet;
use App\Domains\Analytics\Exports\Sheets\CasesSheet;
use App\Domains\Analytics\Exports\Sheets\InactivePatientsSheet;
use App\Domains\Analytics\Exports\Sheets\SchedulingSheet;
use App\Domains\Analytics\Exports\Sheets\SummarySheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class AnalyticsExport implements WithMultipleSheets
{
    /**
     * @param  array<string, mixed>  $statCards
     * @param  array<string, mixed>  $bookedVsCompleted
     * @param  array<string, mixed>  $appointmentStatus
     * @param  array<string, mixed>  $casesOpenedVsClosed
     * @param  array<string, mixed>  $bodyAreas
     * @param  array<string, mixed>  $caseSeverity
     * @param  array<string, mixed>  $busiestDays
     * @param  array<string, mixed>  $peakHours
     * @param  array<string, mixed>  $inactivePatients
     */
    public function __construct(
        private readonly array $statCards,
        private readonly array $bookedVsCompleted,
        private readonly array $appointmentStatus,
        private readonly array $casesOpenedVsClosed,
        private readonly array $bodyAreas,
        private readonly array $caseSeverity,
        private readonly array $busiestDays,
        private readonly array $peakHours,
        private readonly array $inactivePatients,
    ) {}

    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        return [
            new SummarySheet($this->statCards),
            new AppointmentsSheet($this->bookedVsCompleted),
            new AppointmentStatusSheet($this->appointmentStatus),
            new CasesSheet($this->casesOpenedVsClosed),
            new BodyAreasSheet($this->bodyAreas),
            new CaseSeveritySheet($this->caseSeverity),
            new SchedulingSheet($this->busiestDays, $this->peakHours),
            new InactivePatientsSheet($this->inactivePatients),
        ];
    }
}
