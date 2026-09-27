<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports;

use App\Domains\Analytics\Physio\Exports\Sheets\AppointmentsSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\BodyAreasSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\BookingLeadTimeSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\CaseCompletionSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\CasesSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\ExerciseUsageSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\NoShowBySlotSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\PainChangeSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\RemindersSentSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\SchedulingSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\SummarySheet;
use App\Domains\Analytics\Physio\Exports\Sheets\UnbookedPatientsSheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class AnalyticsExport implements WithMultipleSheets
{
    /**
     * A null metric was not granted by the therapist's plan: its sheet is
     * omitted entirely. Appointments by status is ungated and always present.
     *
     * Sheet order follows the page: summary, appointment outcomes and the
     * clinical insights card, reminders, caseload, attendance, demand, then
     * the named patient list and the reference sections (exercise usage, body
     * areas) that sit low on the page.
     *
     * @param  array<string, mixed>|null  $statCards
     * @param  array<string, mixed>  $appointmentsByStatus
     * @param  array<string, mixed>|null  $casesOpenedVsClosed
     * @param  array<string, mixed>|null  $caseCompletionRate
     * @param  array<string, mixed>|null  $busiestDays
     * @param  array<string, mixed>|null  $peakHours
     * @param  array<string, mixed>|null  $unbookedPatients
     * @param  array<string, mixed>|null  $exerciseUsage
     * @param  array<string, mixed>|null  $bodyAreas
     * @param  array<string, mixed>|null  $remindersSentStat
     * @param  array<string, mixed>|null  $remindersSent
     * @param  array<string, mixed>|null  $noShowBySlot
     * @param  array<string, mixed>|null  $bookingLeadTime
     * @param  array<string, mixed>|null  $clinicalPainChange
     */
    public function __construct(
        private readonly ?array $statCards,
        private readonly array $appointmentsByStatus,
        private readonly ?array $casesOpenedVsClosed,
        private readonly ?array $caseCompletionRate,
        private readonly ?array $busiestDays,
        private readonly ?array $peakHours,
        private readonly ?array $unbookedPatients,
        private readonly ?array $exerciseUsage,
        private readonly ?array $bodyAreas,
        private readonly ?array $remindersSentStat,
        private readonly ?array $remindersSent,
        private readonly ?array $noShowBySlot,
        private readonly ?array $bookingLeadTime,
        private readonly ?array $clinicalPainChange,
    ) {}

    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        return array_values(array_filter([
            $this->statCards !== null ? new SummarySheet($this->statCards) : null,
            new AppointmentsSheet($this->appointmentsByStatus),
            $this->clinicalPainChange !== null ? new PainChangeSheet($this->clinicalPainChange) : null,
            $this->remindersSentStat !== null && $this->remindersSent !== null
                ? new RemindersSentSheet($this->remindersSentStat, $this->remindersSent)
                : null,
            $this->casesOpenedVsClosed !== null ? new CasesSheet($this->casesOpenedVsClosed) : null,
            $this->caseCompletionRate !== null ? new CaseCompletionSheet($this->caseCompletionRate) : null,
            $this->noShowBySlot !== null ? new NoShowBySlotSheet($this->noShowBySlot) : null,
            $this->bookingLeadTime !== null ? new BookingLeadTimeSheet($this->bookingLeadTime) : null,
            $this->busiestDays !== null || $this->peakHours !== null
                ? new SchedulingSheet($this->busiestDays, $this->peakHours)
                : null,
            $this->unbookedPatients !== null ? new UnbookedPatientsSheet($this->unbookedPatients) : null,
            $this->exerciseUsage !== null ? new ExerciseUsageSheet($this->exerciseUsage) : null,
            $this->bodyAreas !== null ? new BodyAreasSheet($this->bodyAreas) : null,
        ]));
    }
}
