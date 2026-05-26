<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class Appointments extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected string $view = 'filament.physio.pages.appointments';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?string $title = 'Appointments';

    protected static ?int $navigationSort = 2;

    // ─── View state (Alpine controls these — Livewire holds for SSR) ───────────
    public string $calendarView = 'month'; // month | week | day

    // ─── Navigation state ────────────────────────────────────────────────────
    public int $currentYear  = 2026;
    public int $currentMonth = 5;  // 1-based
    public int $currentDay   = 26;

    // ─── Search / filter ──────────────────────────────────────────────────────
    public string $search      = '';
    public string $statusFilter = 'all'; // all | scheduled | confirmed | completed | cancelled | noshow

    // ─── Slide-over state ─────────────────────────────────────────────────────
    public bool   $showSlideover   = false;
    public string $newPatient      = '';
    public string $newDate         = '2026-05-26';
    public string $newTime         = '10:00';
    public string $newDuration     = '45';
    public string $newType         = 'Follow-up';
    public string $newCase         = '';
    public string $newNotes        = '';
    public bool   $showConflictWarn = false;

    // ─── Detail panel ─────────────────────────────────────────────────────────
    public bool   $showDetail    = false;
    public int    $detailApptId  = 0;

    // ─── Static demo data — NO DB ─────────────────────────────────────────────

    /**
     * All appointment types allowed by the PRD.
     */
    public function getAppointmentTypes(): array
    {
        return ['Initial', 'Follow-up', 'Re-assessment', 'Discharge'];
    }

    /**
     * Duration options in minutes.
     */
    public function getDurationOptions(): array
    {
        return ['30', '45', '60', '90'];
    }

    /**
     * Static demo appointments — replace with DB query when backend is ready.
     * Shape must match exactly — do not add or remove keys.
     */
    public function getAppointments(): array
    {
        return [
            ['id' => 1,  'date' => '2026-05-25', 'time' => '09:00', 'duration' => 45, 'name' => 'Ahmad Nassar',   'type' => 'Follow-up',    'status' => 'completed', 'case' => 'Lower back pain'],
            ['id' => 2,  'date' => '2026-05-25', 'time' => '10:00', 'duration' => 60, 'name' => 'Lina Frem',      'type' => 'Initial',      'status' => 'completed', 'case' => ''],
            ['id' => 3,  'date' => '2026-05-26', 'time' => '09:30', 'duration' => 45, 'name' => 'Sara Khalil',    'type' => 'Follow-up',    'status' => 'confirmed', 'case' => 'Left knee rehab'],
            ['id' => 4,  'date' => '2026-05-26', 'time' => '11:00', 'duration' => 30, 'name' => 'Omar Khoury',    'type' => 'Re-assessment','status' => 'scheduled', 'case' => 'Shoulder impingement'],
            ['id' => 5,  'date' => '2026-05-26', 'time' => '14:00', 'duration' => 60, 'name' => 'Maya Haddad',    'type' => 'Initial',      'status' => 'scheduled', 'case' => ''],
            ['id' => 6,  'date' => '2026-05-27', 'time' => '09:00', 'duration' => 45, 'name' => 'Ziad Atwi',      'type' => 'Follow-up',    'status' => 'scheduled', 'case' => 'Post-op knee'],
            ['id' => 7,  'date' => '2026-05-27', 'time' => '10:30', 'duration' => 45, 'name' => 'Nour Saad',      'type' => 'Follow-up',    'status' => 'cancelled', 'case' => 'Lower back pain'],
            ['id' => 8,  'date' => '2026-05-28', 'time' => '10:00', 'duration' => 45, 'name' => 'Ahmad Nassar',   'type' => 'Follow-up',    'status' => 'scheduled', 'case' => 'Lower back pain'],
            ['id' => 9,  'date' => '2026-05-28', 'time' => '14:30', 'duration' => 60, 'name' => 'Karim Frem',     'type' => 'Initial',      'status' => 'scheduled', 'case' => ''],
            ['id' => 10, 'date' => '2026-05-29', 'time' => '09:00', 'duration' => 45, 'name' => 'Lina Frem',      'type' => 'Follow-up',    'status' => 'noshow',    'case' => 'Cervical strain'],
            ['id' => 11, 'date' => '2026-05-21', 'time' => '10:00', 'duration' => 45, 'name' => 'Sara Khalil',    'type' => 'Follow-up',    'status' => 'completed', 'case' => 'Left knee rehab'],
            ['id' => 12, 'date' => '2026-05-19', 'time' => '09:00', 'duration' => 60, 'name' => 'Omar Khoury',    'type' => 'Initial',      'status' => 'completed', 'case' => 'Shoulder impingement'],
            ['id' => 13, 'date' => '2026-05-12', 'time' => '11:00', 'duration' => 45, 'name' => 'Maya Haddad',    'type' => 'Follow-up',    'status' => 'completed', 'case' => ''],
            ['id' => 14, 'date' => '2026-05-14', 'time' => '09:30', 'duration' => 30, 'name' => 'Ziad Atwi',      'type' => 'Initial',      'status' => 'completed', 'case' => 'Post-op knee'],
        ];
    }

    /**
     * Patient names for the search dropdown (demo only).
     */
    public function getPatientSuggestions(): array
    {
        return [
            'Ahmad Nassar',
            'Lina Frem',
            'Sara Khalil',
            'Omar Khoury',
            'Maya Haddad',
            'Ziad Atwi',
            'Nour Saad',
            'Karim Frem',
        ];
    }

    // ─── Stat card helpers ────────────────────────────────────────────────────

    public function getWeekSessionsCount(): int
    {
        // Demo: count appointments in current week (May 25–31)
        return collect($this->getAppointments())
            ->filter(fn($a) => $a['date'] >= '2026-05-25' && $a['date'] <= '2026-05-31'
                && $a['status'] !== 'cancelled')
            ->count();
    }

    public function getPatientsThisWeekCount(): int
    {
        return collect($this->getAppointments())
            ->filter(fn($a) => $a['date'] >= '2026-05-25' && $a['date'] <= '2026-05-31'
                && $a['status'] !== 'cancelled')
            ->pluck('name')
            ->unique()
            ->count();
    }

    public function getCancelledThisWeekCount(): int
    {
        return collect($this->getAppointments())
            ->filter(fn($a) => $a['date'] >= '2026-05-25' && $a['date'] <= '2026-05-31'
                && $a['status'] === 'cancelled')
            ->count();
    }

    // ─── Filtered appointments for search ────────────────────────────────────

    public function getFilteredAppointments(): array
    {
        $appts = $this->getAppointments();

        if (!blank($this->search)) {
            $term = strtolower($this->search);
            $appts = array_filter($appts, fn($a) =>
                str_contains(strtolower($a['name']), $term) ||
                str_contains(strtolower($a['case']), $term)
            );
        }

        if ($this->statusFilter !== 'all') {
            $appts = array_filter($appts, fn($a) => $a['status'] === $this->statusFilter);
        }

        return array_values($appts);
    }

    // ─── Actions (UI-only stubs — wire DB logic in here later) ───────────────

    public function openSlideover(): void
    {
        $this->reset('newPatient', 'newCase', 'newNotes', 'showConflictWarn');
        $this->newDate     = '2026-05-26';
        $this->newTime     = '10:00';
        $this->newDuration = '45';
        $this->newType     = 'Follow-up';
        $this->showSlideover = true;
    }

    public function closeSlideover(): void
    {
        $this->showSlideover    = false;
        $this->showConflictWarn = false;
    }

    public function saveAppointment(): void
    {
        // Demo: first click shows conflict warning, second click closes
        if (! $this->showConflictWarn) {
            $this->showConflictWarn = true;
            return;
        }
        $this->closeSlideover();
    }

    public function openDetail(int $id): void
    {
        $this->detailApptId = $id;
        $this->showDetail   = true;
    }

    public function closeDetail(): void
    {
        $this->showDetail   = false;
        $this->detailApptId = 0;
    }

    public function getDetailAppointment(): ?array
    {
        if ($this->detailApptId === 0) {
            return null;
        }

        foreach ($this->getAppointments() as $a) {
            if ($a['id'] === $this->detailApptId) {
                return $a;
            }
        }

        return null;
    }

    // ─── Navigation ───────────────────────────────────────────────────────────

    public function navigatePrev(): void
    {
        if ($this->calendarView === 'month') {
            $this->currentMonth--;
            if ($this->currentMonth < 1) {
                $this->currentMonth = 12;
                $this->currentYear--;
            }
        } elseif ($this->calendarView === 'week') {
            $date = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->subWeek();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        } else {
            $date = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->subDay();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        }
    }

    public function navigateNext(): void
    {
        if ($this->calendarView === 'month') {
            $this->currentMonth++;
            if ($this->currentMonth > 12) {
                $this->currentMonth = 1;
                $this->currentYear++;
            }
        } elseif ($this->calendarView === 'week') {
            $date = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->addWeek();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        } else {
            $date = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->addDay();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        }
    }

    public function goToday(): void
    {
        $this->currentYear  = 2026;
        $this->currentMonth = 5;
        $this->currentDay   = 26;
    }

    public function switchToDay(int $year, int $month, int $day): void
    {
        $this->currentYear  = $year;
        $this->currentMonth = $month;
        $this->currentDay   = $day;
        $this->calendarView = 'day';
    }

    // ─── Blade helpers ────────────────────────────────────────────────────────

    public function getMonthName(): string
    {
        return \Carbon\Carbon::create($this->currentYear, $this->currentMonth, 1)->format('F');
    }

    public function getCalendarTitle(): string
    {
        if ($this->calendarView === 'month') {
            return $this->getMonthName() . ' ' . $this->currentYear;
        }

        if ($this->calendarView === 'week') {
            $date    = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
            $sunday  = $date->copy()->startOfWeek(\Carbon\Carbon::SUNDAY);
            $saturday = $sunday->copy()->addDays(6);
            return $sunday->format('M d') . ' – ' . $saturday->format('M d, Y');
        }

        return \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)
            ->format('D, M d Y');
    }

    /**
     * Returns days grid for the monthly view.
     * Each cell: ['date' => 'YYYY-MM-DD', 'day' => int, 'currentMonth' => bool, 'isToday' => bool, 'appointments' => []]
     */
    public function getMonthGrid(): array
    {
        $firstDay     = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, 1);
        $startOfGrid  = $firstDay->copy()->startOfWeek(\Carbon\Carbon::SUNDAY);
        $daysInMonth  = $firstDay->daysInMonth;
        $today        = '2026-05-26'; // demo today
        $appts        = collect($this->getFilteredAppointments());

        $grid = [];
        $cursor = $startOfGrid->copy();

        // Only render rows needed — 5 rows (35 cells) or 6 rows (42 cells)
        $rowsNeeded = (int) ceil(($firstDay->dayOfWeek + $daysInMonth) / 7);
        $totalCells = $rowsNeeded * 7;
        for ($i = 0; $i < $totalCells; $i++) {
            $ds = $cursor->format('Y-m-d');
            $grid[] = [
                'date'         => $ds,
                'day'          => (int) $cursor->day,
                'currentMonth' => (int) $cursor->month === $this->currentMonth,
                'isToday'      => $ds === $today,
                'appointments' => $appts->filter(fn($a) => $a['date'] === $ds)->values()->all(),
            ];
            $cursor->addDay();
        }

        return $grid;
    }

    /**
     * Returns 7 day columns for the weekly view.
     * Each column: ['date' => 'YYYY-MM-DD', 'label' => 'Mon', 'dayNum' => int, 'isToday' => bool, 'appointments' => []]
     */
    public function getWeekColumns(): array
    {
        $date    = \Carbon\Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
        $sunday  = $date->copy()->startOfWeek(\Carbon\Carbon::SUNDAY);
        $today   = '2026-05-26';
        $appts   = collect($this->getFilteredAppointments());

        $cols = [];
        for ($i = 0; $i < 7; $i++) {
            $d  = $sunday->copy()->addDays($i);
            $ds = $d->format('Y-m-d');
            $cols[] = [
                'date'         => $ds,
                'label'        => $d->format('D'),
                'dayNum'       => (int) $d->day,
                'isToday'      => $ds === $today,
                'appointments' => $appts->filter(fn($a) => $a['date'] === $ds)
                    ->sortBy('time')->values()->all(),
            ];
        }

        return $cols;
    }

    /**
     * Returns appointments for the daily view, sorted by time.
     */
    public function getDayAppointments(): array
    {
        $ds = sprintf('%04d-%02d-%02d', $this->currentYear, $this->currentMonth, $this->currentDay);

        return collect($this->getFilteredAppointments())
            ->filter(fn($a) => $a['date'] === $ds)
            ->sortBy('time')
            ->values()
            ->all();
    }

    /**
     * Hours shown in the week/day time column (08:00 – 17:00).
     */
    public function getHourSlots(): array
    {
        return ['08:00','09:00','10:00','11:00','12:00','13:00','14:00','15:00','16:00','17:00'];
    }

    /**
     * Convert HH:MM + duration to top/height px values for absolute positioning.
     * Base: 08:00, each hour = 56px.
     */
    public function getApptPosition(string $time, int $duration): array
    {
        [$hh, $mm] = array_map('intval', explode(':', $time));
        $top    = ($hh - 8) * 56 + (int) ($mm / 60 * 56);
        $height = max((int) ($duration / 60 * 56), 36);

        return ['top' => $top, 'height' => $height];
    }
}