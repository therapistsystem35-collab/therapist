<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\Carbon;

/**
 * Legacy grid and time calculations retained for rollback reference and test coverage.
 *
 * Superseded at runtime by FullCalendar, but verified by feature tests.
 */
trait ManagesLegacyCalendarViews
{
    /** @legacy-inactive */
    protected ?array $cachedHourSlots = null;

    protected function appointmentLegacyRepository(): IAppointmentRepository
    {
        if (isset($this->repository)) {
            return $this->repository;
        }

        return app(IAppointmentRepository::class);
    }

    protected function legacyTherapistId(): int
    {
        if (method_exists($this, 'therapistId')) {
            return $this->therapistId();
        }

        return (int) auth()->id();
    }

    protected function legacyToolbarGuestNameFilter(): ?string
    {
        if (method_exists($this, 'toolbarGuestNameFilter')) {
            return $this->toolbarGuestNameFilter();
        }

        return null;
    }

    /**
     * Returns days grid for the monthly view.
     * Each cell: ['date','day','currentMonth','isToday','appointments'].
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getMonthGrid(): array
    {
        $firstDay = Carbon::create($this->currentYear, $this->currentMonth, 1);
        $startOfGrid = $firstDay->copy()->startOfWeek(Carbon::SUNDAY);
        $daysInMonth = $firstDay->daysInMonth;
        $today = Carbon::now()->toDateString();

        $dotData = $this->appointmentLegacyRepository()->getForMonth(
            therapistId: $this->legacyTherapistId(),
            year: $this->currentYear,
            month: $this->currentMonth,
            status: $this->statusFilter !== 'all' ? $this->statusFilter : null,
            patientId: $this->toolbarSelectedPatientId > 0 ? $this->toolbarSelectedPatientId : null,
            locationType: $this->locationFilter !== 'all' ? $this->locationFilter : null,
            guestName: $this->legacyToolbarGuestNameFilter(),
        );

        $byDate = $dotData->groupBy(
            fn ($row) => $row->date->format('Y-m-d'),
        );

        $grid = [];
        $cursor = $startOfGrid->copy();
        $rowsNeeded = (int) ceil(($firstDay->dayOfWeek + $daysInMonth) / 7);
        $totalCells = $rowsNeeded * 7;

        for ($i = 0; $i < $totalCells; $i++) {
            $ds = $cursor->format('Y-m-d');
            $dayDots = $byDate->get($ds, collect());

            $grid[] = [
                'date' => $ds,
                'day' => (int) $cursor->day,
                'currentMonth' => (int) $cursor->month === $this->currentMonth,
                'isToday' => $ds === $today,
                'appointments' => $dayDots,
            ];
            $cursor->addDay();
        }

        return $grid;
    }

    /**
     * Returns 7 day columns for the weekly view with full overlap-column layout.
     *
     * @return array<int, array{
     *     date: string, label: string, dayNum: int, isToday: bool,
     *     positioned: array<int, array{appointment: mixed, column: int, totalColumns: int}>
     * }>
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getWeekColumnsWithPositions(): array
    {
        $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
        $weekStart = $date->copy()->startOfWeek(Carbon::SUNDAY);

        $appointments = $this->appointmentLegacyRepository()->getForRange(
            therapistId: $this->legacyTherapistId(),
            start: $weekStart->format('Y-m-d'),
            end: $weekStart->copy()->addDays(6)->format('Y-m-d'),
            status: $this->statusFilter !== 'all' ? $this->statusFilter : null,
            patientId: $this->toolbarSelectedPatientId > 0
                ? $this->toolbarSelectedPatientId : null,
            locationType: $this->locationFilter !== 'all' ? $this->locationFilter : null,
            guestName: $this->legacyToolbarGuestNameFilter(),
        );

        $byDate = $appointments->groupBy(fn ($a) => $a->date->format('Y-m-d'));
        $today = Carbon::now()->toDateString();

        $cols = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $ds = $d->format('Y-m-d');

            $dayAppts = $byDate->get($ds, collect())->sortBy('time')->values()->all();

            $columns = [];
            $positioned = [];

            foreach ($dayAppts as $appt) {
                [$hh, $mm] = array_map('intval', explode(':', substr((string) $appt->time, 0, 5)));
                $startMin = $hh * 60 + $mm;
                $endMin = $startMin + (int) $appt->duration;

                $assigned = -1;
                foreach ($columns as $colIdx => $colEndMin) {
                    if ($startMin >= $colEndMin) {
                        $assigned = $colIdx;
                        $columns[$colIdx] = $endMin;
                        break;
                    }
                }
                if ($assigned === -1) {
                    $assigned = count($columns);
                    $columns[$assigned] = $endMin;
                }

                $positioned[] = [
                    'appointment' => $appt,
                    'column' => $assigned,
                ];
            }

            $totalColumns = max(1, count($columns));

            $positioned = array_map(
                fn ($item) => array_merge($item, ['totalColumns' => $totalColumns]),
                $positioned,
            );

            $cols[] = [
                'date' => $ds,
                'label' => $d->format('D'),
                'dayNum' => (int) $d->day,
                'isToday' => $ds === $today,
                'positioned' => $positioned,
            ];
        }

        return $cols;
    }

    /**
     * Returns appointments for the daily view, sorted by time.
     *
     * @return array<int, \App\Domains\Appointments\Models\AppointmentSchedule>
     */
    public function getDayAppointments(): array
    {
        $date = sprintf(
            '%04d-%02d-%02d',
            $this->currentYear,
            $this->currentMonth,
            $this->currentDay,
        );

        return $this->appointmentLegacyRepository()
            ->getForDate(
                therapistId: $this->legacyTherapistId(),
                date: $date,
                status: $this->statusFilter !== 'all' ? $this->statusFilter : null,
                patientId: $this->toolbarSelectedPatientId > 0 ? $this->toolbarSelectedPatientId : null,
                locationType: $this->locationFilter !== 'all' ? $this->locationFilter : null,
                guestName: $this->legacyToolbarGuestNameFilter(),
            )
            ->all();
    }

    /**
     * Lay out the day's appointments into side-by-side columns whenever the
     * same time window is double-booked.
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getDayAppointmentsWithColumns(): array
    {
        $appts = $this->getDayAppointments();

        if ($appts === []) {
            return [];
        }

        $columnEnds = [];
        $rows = [];

        foreach ($appts as $appt) {
            [$hh, $mm] = array_map('intval', explode(':', substr((string) $appt->time, 0, 5)));
            $startMin = $hh * 60 + $mm;
            $endMin = $startMin + (int) $appt->duration;

            $assigned = -1;
            foreach ($columnEnds as $colIdx => $colEnd) {
                if ($startMin >= $colEnd) {
                    $assigned = $colIdx;
                    $columnEnds[$colIdx] = $endMin;
                    break;
                }
            }

            if ($assigned === -1) {
                $assigned = count($columnEnds);
                $columnEnds[$assigned] = $endMin;
            }

            $rows[] = [
                'appointment' => $appt,
                'column' => $assigned,
            ];
        }

        $totalColumns = count($columnEnds);

        return array_map(
            static fn (array $row): array => $row + ['totalColumns' => $totalColumns],
            $rows,
        );
    }

    /**
     * Visit number for any appointment row (not just the open detail).
     *
     * Count of non-cancelled appointments for the same (therapist, patient) pair
     * up to and including the given appointment's id.
     */
    public function getVisitNumber(AppointmentSchedule $appt): int
    {
        return $this->appointmentLegacyRepository()->visitNumberFor(
            $this->legacyTherapistId(),
            (int) $appt->id,
            $appt->patient_id !== null ? (int) $appt->patient_id : null,
        );
    }

    /**
     * Total contact hours booked for the day currently rendered in the day view.
     */
    public function getDayTotalHours(): string
    {
        $totalMinutes = (int) collect($this->getDayAppointments())
            ->reject(static fn ($a): bool => $a->status === AppointmentStatus::Cancelled)
            ->sum(static fn ($a): int => (int) $a->duration);

        if ($totalMinutes === 0) {
            return '0m';
        }

        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        if ($hours === 0) {
            return "{$minutes}m";
        }

        if ($minutes === 0) {
            return "{$hours}h";
        }

        return "{$hours}h {$minutes}m";
    }

    /**
     * Hour slots for the current calendar view, dynamically sized.
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     *
     * @return array<int, string> e.g. ['07:00', '08:00', ..., '20:00']
     */
    public function getHourSlots(): array
    {
        if ($this->cachedHourSlots !== null) {
            return $this->cachedHourSlots;
        }

        if ($this->calendarView === 'day') {
            $appts = $this->getDayAppointments();
        } else {
            $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
            $weekStart = $date->copy()->startOfWeek(Carbon::SUNDAY);
            $weekEnd = $weekStart->copy()->addDays(6);

            $appts = $this->appointmentLegacyRepository()->getForRange(
                therapistId: $this->legacyTherapistId(),
                start: $weekStart->format('Y-m-d'),
                end: $weekEnd->format('Y-m-d'),
            )->all();
        }

        if ($appts === []) {
            return $this->cachedHourSlots = $this->buildHourSlots(8, 17);
        }

        $earliestHour = collect($appts)->min(static function ($a): int {
            $time = is_object($a) ? (string) $a->time : ($a['time'] ?? '08:00');

            return (int) substr($time, 0, 2);
        });

        $latestHour = collect($appts)->max(static function ($a): int {
            $time = is_object($a) ? (string) $a->time : ($a['time'] ?? '08:00');
            $duration = is_object($a) ? (int) $a->duration : (int) ($a['duration'] ?? 45);
            $hh = (int) substr($time, 0, 2);
            $mm = (int) substr($time, 3, 2);
            $endMin = $hh * 60 + $mm + $duration;

            return (int) ceil($endMin / 60);
        });

        $startHour = max(0, (int) $earliestHour - 1);
        $endHour = min(23, max((int) $latestHour + 1, $startHour + 8));

        return $this->cachedHourSlots = $this->buildHourSlots($startHour, $endHour);
    }

    /**
     * Inclusive HH:00 list between two whole hours.
     *
     * @return array<int, string>
     */
    protected function buildHourSlots(int $startHour, int $endHour): array
    {
        $slots = [];
        for ($h = $startHour; $h <= $endHour; $h++) {
            $slots[] = sprintf('%02d:00', $h);
        }

        return $slots;
    }

    /**
     * First hour rendered in the day/week time grid.
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getGridStartHour(): int
    {
        $slots = $this->getHourSlots();

        if ($slots === []) {
            return 8;
        }

        return (int) substr($slots[0], 0, 2);
    }

    /**
     * Convert HH:MM + duration into top/height px values for absolute positioning.
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getApptPosition(string $time, int $duration): array
    {
        [$hh, $mm] = array_map('intval', explode(':', $time));
        $gridStart = $this->getGridStartHour();
        $top = ($hh - $gridStart) * 56 + (int) ($mm / 60 * 56);
        $height = max((int) ($duration / 60 * 56), 36);

        return ['top' => max(0, $top), 'height' => $height];
    }
}
