<?php

declare(strict_types=1);

/**
 * getMonthGrid(), getWeekColumnsWithPositions(), getDayAppointmentsWithColumns(),
 * getApptPosition(), getHourSlots(), getGridStartHour(), buildHourSlots(),
 * getVisitNumber() are unused at runtime since FullCalendar migration (see
 * appointments.blade.php) but retained for test coverage and rollback reference.
 */

namespace App\Filament\Physio\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CancelAppointmentAction;
use App\Domains\Appointments\Actions\CompleteAppointmentAction;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Actions\DeleteAppointmentAction;
use App\Domains\Appointments\Actions\MarkNoShowAction;
use App\Domains\Appointments\Actions\RescheduleAppointmentAction;
use App\Domains\Appointments\Actions\RescheduleToScheduledAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\AppointmentNotEditableException;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class Appointments extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected string $view = 'filament.physio.pages.appointments';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?string $title = 'Appointments';

    protected static ?int $navigationSort = 2;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    // ─── Repository — injected for read queries only ──────────────────────────
    // Writes always go through Action classes resolved via app() at call time.
    // Livewire reconstructs the component with `new $class()` on every request,
    // so the constructor cannot receive DI arguments. boot() is the documented
    // hook for re-running per-request dependency resolution — it fires on both
    // the initial mount AND every subsequent hydration, with full method-level
    // container injection. The repository is private = never serialized into
    // the JS snapshot.

    private IAppointmentRepository $repository;

    public function boot(IAppointmentRepository $repository): void
    {
        $this->repository = $repository;
    }

    // ─── View state (Alpine controls these — Livewire holds for SSR) ───────────
    // Default is `day` because therapists open this page asking "what's next
    // today?" — landing on the month grid forced an extra click on every
    // session. mount() also overrides $currentDay so the day view starts
    // pinned to today regardless of how stale the property defaults are.
    public string $calendarView = 'day'; // month | week | day

    // ─── Navigation state ────────────────────────────────────────────────────
    // These literals exist purely as PHP-level fallbacks; mount() always
    // rewrites them to today before the first render.
    public int $currentYear  = 2026;
    public int $currentMonth = 5;
    public int $currentDay   = 26;

    /**
     * Pin the calendar to today + day view on first render.
     *
     * Called once per Livewire lifecycle (Filament's full-page mount), so
     * later navigation (`navigatePrev`, `switchToDay`, etc.) keeps the
     * therapist's chosen day — only the initial load is forced to today.
     */
    public function mount(): void
    {
        $today              = Carbon::now();
        $this->currentYear  = (int) $today->year;
        $this->currentMonth = (int) $today->month;
        $this->currentDay   = (int) $today->day;
        $this->calendarView = 'day';
    }

    // ─── Search / filter ──────────────────────────────────────────────────────
    public string $statusFilter = 'all';

    public function updatedStatusFilter(): void
    {
        $this->dispatch('appointments-updated');
    }

    // Toolbar patient filter — separate from the slide-over patient search.
    public string $toolbarPatientSearch        = '';
    public int    $toolbarSelectedPatientId    = 0;
    public array  $toolbarPatientResults       = [];

    // ─── Slide-over state ─────────────────────────────────────────────────────
    public bool   $showSlideover    = false;
    public string $newPatient       = '';
    public int    $selectedPatientId = 0;
    /** @var string Display name locked in when a dropdown result is chosen. */
    public string $selectedPatientLabel = '';
    public string $newDate          = '2026-05-26';
    public string $newTime          = '09:00';
    public string $newTimeHour      = '9';
    public string $newTimeMinute    = '00';
    public string $newTimePeriod    = 'AM';
    public string $newDuration      = '45';
    public string $newType          = 'followup';
    public string $newNotes         = '';

    /**
     * Live-search results for the patient typeahead in the slide-over.
     * Populated by updatedNewPatient(); cleared on selection or close.
     * Each entry carries `id`, the formatted `name`, and (optionally) the
     * patient's stored phone so the dropdown can render both as a single
     * "name on top, phone below" hit — therapists asked for an at-a-glance
     * disambiguator when two patients share a first name.
     *
     * @var array<int, array{id:int, name:string, phone:string|null}>
     */
    public array $patientSearchResults = [];

    // Edit-mode flags — server-controlled only; client JS must NOT mutate them.
    //
    // editingApptId is stored as an **encrypted** string (EncryptedId::encode)
    // — never a raw int. The encrypted token round-trips through the JS
    // snapshot, but the raw id is only ever derived server-side via
    // EncryptedId::decode() inside openEdit() / saveAppointment().
    #[Locked] public bool   $isEditing       = false;
    #[Locked] public string $editingApptId   = '';
    #[Locked] public int    $editingInjuryId = 0;

    // Display-only patient name in edit mode — read-only label, no security
    // surface, so #[Locked] is not required.
    public string $editingPatientName = '';

    // ─── Detail panel ─────────────────────────────────────────────────────────
    public bool $showDetail    = false;
    public int  $detailApptId  = 0;

    // ─── Static UI helpers (form options) ─────────────────────────────────────

    /**
     * Display labels for the type selector in the slide-over.
     */
    public function getAppointmentTypes(): array
    {
        return array_map(
            static fn (AppointmentType $t): string => $t->label(),
            AppointmentType::cases(),
        );
    }

    public function getDurationOptions(): array
    {
        return ['30', '45', '60', '90'];
    }

    public function getDurationMin(): int
    {
        return AppointmentFieldGuard::DURATION_MIN;
    }

    public function getDurationMax(): int
    {
        return AppointmentFieldGuard::DURATION_MAX;
    }

    /**
     * Hour options (1–12) for the appointment time picker.
     *
     * @return list<string>
     */
    public function getTimeHourOptions(): array
    {
        return array_map(
            static fn (int $hour): string => (string) $hour,
            range(1, 12),
        );
    }

    /**
     * Minute options (00–59) for the appointment time picker.
     *
     * @return list<string>
     */
    public function getTimeMinuteOptions(): array
    {
        return array_map(
            static fn (int $minute): string => str_pad((string) $minute, 2, '0', STR_PAD_LEFT),
            range(0, 59),
        );
    }

    /**
     * @return list<string>
     */
    public function getTimePeriodOptions(): array
    {
        return ['AM', 'PM'];
    }

    // ─── Therapist id helper — NEVER a public property ───────────────────────
    // Storing it as a public field would serialize it into the Livewire JS
    // snapshot, where a malicious client could rewrite it before submit.

    private function therapistId(): int
    {
        return (int) auth()->id();
    }

    /**
     * Full patient display name including optional middle name.
     *
     * @param object{first_name?:string|null,middle_name?:string|null,last_name?:string|null}|null $user
     */
    private function patientUserDisplayName(?object $user): string
    {
        if ($user === null) {
            return '';
        }

        return trim(collect([
            $user->first_name ?? null,
            $user->middle_name ?? null,
            $user->last_name ?? null,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
    }

    private function appointmentPatientDisplayName(AppointmentSchedule $appt): string
    {
        if (filled($appt->guest_patient_name)) {
            return trim((string) $appt->guest_patient_name);
        }

        return $this->patientUserDisplayName($appt->patient?->user);
    }

    private function normalizeNewTimeFields(): void
    {
        $hourRaw   = preg_replace('/\D/', '', $this->newTimeHour) ?? '';
        $minuteRaw = preg_replace('/\D/', '', $this->newTimeMinute) ?? '';

        $hour   = $hourRaw === '' ? 9 : (int) $hourRaw;
        $minute = $minuteRaw === '' ? 0 : (int) $minuteRaw;

        $this->newTimeHour   = (string) max(1, min(12, $hour));
        $this->newTimeMinute = str_pad((string) max(0, min(59, $minute)), 2, '0', STR_PAD_LEFT);
    }

    private function syncNewTimeFromFields(): void
    {
        $this->normalizeNewTimeFields();
        $this->newTime = $this->composeNewTime24();
    }

    public function setAppointmentTimePeriod(string $period): void
    {
        $this->newTimePeriod = strtoupper($period) === 'PM' ? 'PM' : 'AM';
        $this->syncNewTimeFromFields();
    }

    private function populateNewTimeFields(string $time24): void
    {
        $parts = explode(':', substr($time24, 0, 5));
        $hour  = isset($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) ? (int) $parts[1] : 0;

        $period = $hour >= 12 ? 'PM' : 'AM';
        $hour12 = $hour % 12;

        if ($hour12 === 0) {
            $hour12 = 12;
        }

        $this->newTimeHour   = (string) $hour12;
        $this->newTimeMinute = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
        $this->newTimePeriod = $period;
        $this->newTime       = $this->composeNewTime24();
    }

    private function composeNewTime24(): string
    {
        $hour   = max(1, min(12, (int) $this->newTimeHour));
        $minute = max(0, min(59, (int) $this->newTimeMinute));
        $period = strtoupper(trim($this->newTimePeriod));

        if ($period !== 'AM' && $period !== 'PM') {
            $period = 'AM';
        }

        $hour24 = $hour % 12;

        if ($period === 'PM') {
            $hour24 += 12;
        }

        return sprintf('%02d:%02d', $hour24, $minute);
    }

    public function updatedNewTimeHour(): void
    {
        $this->syncNewTimeFromFields();
    }

    public function updatedNewTimeMinute(): void
    {
        $this->syncNewTimeFromFields();
    }

    public function updatedNewTimePeriod(): void
    {
        $this->syncNewTimeFromFields();
    }

    public function updatedNewTime(): void
    {
        $this->populateNewTimeFields($this->newTime);
    }

    // ─── Stat card helpers — cached for 30s per therapist ─────────────────────
    // Therapist UX feedback: the three "this week" tiles told the wrong
    // story — full-week totals (Mon-Sun) didn't tell the therapist what
    // *remained* on their plate. The new tiles are: today's plan, the
    // scheduled rows still ahead this week (Sun-Sat to match the calendar
    // grid), and the missed-this-week count that flags lapsed sessions
    // needing a reschedule. 30s TTL keeps the dashboard responsive
    // immediately after a status change while still amortizing the COUNT(*)
    // queries across the typical render storm of a busy clinic.

    public function getTodayCount(): int
    {
        // All statuses on today's date — aligns with the day-view header
        // total when statusFilter is "all" and the calendar shows today.
        $tid   = $this->therapistId();
        $today = Carbon::now()->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$tid}:appt_today_count",
            Carbon::now()->addSeconds(30),
            fn (): int => $this->repository->countForDate($tid, $today),
        );
    }

    public function getRemainingWeekCount(): int
    {
        $tid     = $this->therapistId();
        $today   = Carbon::now()->format('Y-m-d');
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$tid}:appt_remaining_week",
            Carbon::now()->addSeconds(30),
            fn (): int => $this->repository->countForRange(
                therapistId: $tid,
                start:       $today,
                end:         $weekEnd,
                status:      AppointmentStatus::Scheduled->value,
            ),
        );
    }

    public function getMissedWeekCount(): int
    {
        $tid       = $this->therapistId();
        $weekStart = Carbon::now()->startOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        $weekEnd   = Carbon::now()->endOfWeek(Carbon::SATURDAY)->format('Y-m-d');

        return (int) cache()->remember(
            "therapist:{$tid}:appt_missed_week",
            Carbon::now()->addSeconds(30),
            fn (): int => $this->repository->countByStatusForWeek(
                therapistId: $tid,
                status:      AppointmentStatus::Missed,
                start:       $weekStart,
                end:         $weekEnd,
            ),
        );
    }

    // ─── Patient live search ─────────────────────────────────────────────────
    // The slide-over typeahead writes to $newPatient via wire:model.live.
    // Livewire then fires updatedNewPatient(), which delegates the actual
    // SQL to the patient repository. No Eloquent queries are issued from
    // inside the component — that boundary is the DDD seam this page enforces.

    /**
     * Fires every time the user types into the patient search input.
     *
     * Sub-2-character terms are intentionally rejected — a single-letter
     * query against `LIKE %x%` would scan a meaningful fraction of every
     * therapist's patient table and pollute the UI with near-misses. Empty
     * input also resets the prior selection so the form cannot silently
     * carry a stale `selectedPatientId` when the user clears the field.
     *
     * The SQL itself lives in PatientRepository::searchForTherapist — this
     * method only owns the trim + lowercase normalization and the result
     * projection (id + display name).
     */
    public function updatedNewPatient(): void
    {
        if (blank($this->newPatient) || strlen($this->newPatient) < 2) {
            $this->patientSearchResults = [];
            $this->selectedPatientId    = 0;
            $this->selectedPatientLabel = '';

            return;
        }

        if ($this->selectedPatientId > 0 && trim($this->newPatient) !== $this->selectedPatientLabel) {
            $this->selectedPatientId    = 0;
            $this->selectedPatientLabel = '';
        }

        $results = app(IPatientRepository::class)
            ->searchForTherapist(
                therapistUserId: $this->therapistId(),
                term:        strtolower(trim($this->newPatient)),
                limit:       10,
            );

        $this->patientSearchResults = $results
            ->map(fn ($p): array => [
                'id'    => (int) $p->id,
                'name'  => $this->patientUserDisplayName($p->user),
                'phone' => $p->user?->phone !== null && $p->user->phone !== ''
                    ? (string) $p->user->phone
                    : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Commit a search result as the chosen patient. Called from the blade
     * dropdown via wire:click. Clearing $patientSearchResults here is what
     * collapses the dropdown without an extra Alpine round-trip.
     */
    public function selectPatient(int $patientId, string $patientName): void
    {
        $this->selectedPatientId    = $patientId;
        $this->selectedPatientLabel = $patientName;
        $this->newPatient           = $patientName;
        $this->patientSearchResults = [];
    }

    /**
     * Keep the typed name as a walk-in — dismiss suggestions without linking
     * a patient profile. Therapists use this when search hits are near-misses
     * (e.g. typing "ali" while "Walid" rows appear) but the typed name is
     * the intended guest label.
     */
    public function useWalkInPatientName(): void
    {
        $this->selectedPatientId    = 0;
        $this->selectedPatientLabel = '';
        $this->patientSearchResults = [];
    }

    // ─── Toolbar patient filter ──────────────────────────────────────────────

    public function updatedToolbarPatientSearch(): void
    {
        $this->toolbarSelectedPatientId = 0;

        if (blank($this->toolbarPatientSearch) || strlen($this->toolbarPatientSearch) < 2) {
            $this->toolbarPatientResults = [];

            return;
        }

        $results = app(IPatientRepository::class)
            ->searchForTherapist(
                therapistUserId: $this->therapistId(),
                term:        trim($this->toolbarPatientSearch),
                limit:       8,
            );

        $this->toolbarPatientResults = $results
            ->map(fn ($p): array => [
                'id'    => (int) $p->id,
                'name'  => $this->patientUserDisplayName($p->user),
                'phone' => $p->user?->phone !== null && $p->user->phone !== ''
                    ? (string) $p->user->phone
                    : null,
            ])
            ->values()
            ->all();
    }

    public function selectToolbarPatient(int $patientId, string $patientName): void
    {
        $this->toolbarSelectedPatientId = $patientId;
        $this->toolbarPatientSearch     = $patientName;
        $this->toolbarPatientResults    = [];

        $this->dispatch('appointments-updated');
    }

    public function clearToolbarPatient(): void
    {
        $this->toolbarSelectedPatientId = 0;
        $this->toolbarPatientSearch     = '';
        $this->toolbarPatientResults    = [];

        $this->dispatch('appointments-updated');
    }

    // ─── Calendar data ───────────────────────────────────────────────────────

    /**
     * FullCalendar event feed for the visible [rangeStart, rangeEnd) window.
     * rangeEnd follows FullCalendar's exclusive-end convention (first instant
     * after the last visible slot). Individual appointments are returned for
     * all views — month included — via getForRange(), not the aggregated
     * getForMonth() dots used by the legacy CSS grid.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCalendarEvents(string $rangeStart, string $rangeEnd): array
    {
        $start = Carbon::parse($rangeStart)->format('Y-m-d');
        $endInclusive = Carbon::parse($rangeEnd)->subSecond()->format('Y-m-d');

        if (Carbon::parse($start)->gt(Carbon::parse($endInclusive))) {
            return [];
        }

        return $this->repository
            ->getForRange(
                therapistId: $this->therapistId(),
                start:       $start,
                end:         $endInclusive,
                status:      $this->statusFilter !== 'all' ? $this->statusFilter : null,
                patientId:   $this->toolbarSelectedPatientId > 0
                                 ? $this->toolbarSelectedPatientId : null,
            )
            ->map(fn (AppointmentSchedule $appt): array => $this->mapAppointmentToCalendarEvent($appt))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAppointmentToCalendarEvent(AppointmentSchedule $appt): array
    {
        $timeHHMM   = substr((string) $appt->time, 0, 5);
        $startAt    = Carbon::parse($appt->date->format('Y-m-d') . ' ' . $timeHHMM);
        $overdue    = $appt->status === AppointmentStatus::Scheduled && $appt->isPast();
        $displayName = $this->appointmentPatientDisplayName($appt);

        return [
            'title'       => $displayName !== '' ? $displayName : '—',
            'start'       => $startAt->toIso8601String(),
            'duration'    => $this->formatCalendarDuration((int) $appt->duration),
            'color'       => $this->appointmentStatusBackgroundColor($appt->status, $overdue),
            'borderColor' => $this->appointmentTypeBorderColor($appt->type),
            'extendedProps' => [
                'status'         => $appt->status->value,
                'type'           => $appt->type->value,
                'appointment_id' => (int) $appt->id,
                'is_guest'       => $appt->patient_id === null,
                'injury_id'      => $appt->injury_id !== null ? (int) $appt->injury_id : null,
                'overdue'        => $overdue,
            ],
        ];
    }

    /**
     * FullCalendar duration string (H:MM) — hours and minutes, never MM > 59.
     */
    private function formatCalendarDuration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins  = $minutes % 60;

        return sprintf('%02d:%02d', $hours, $mins);
    }

    private function appointmentStatusBackgroundColor(AppointmentStatus $status, bool $overdue): string
    {
        if ($overdue) {
            return '#fef9c3';
        }

        return match ($status) {
            AppointmentStatus::Scheduled => '#dbeafe',
            AppointmentStatus::Completed => '#e5e7eb',
            AppointmentStatus::Missed    => '#fecaca',
            AppointmentStatus::Cancelled => '#f3f4f6',
        };
    }

    private function appointmentTypeBorderColor(AppointmentType $type): string
    {
        return match ($type) {
            AppointmentType::Initial      => '#7c3aed',
            AppointmentType::FollowUp     => '#1a7abf',
            AppointmentType::ReAssessment => '#d97706',
            AppointmentType::Discharge    => '#059669',
        };
    }

    /**
     * Maps $calendarView to the FullCalendar view name used by the JS layer.
     */
    public function getFullCalendarViewName(): string
    {
        return match ($this->calendarView) {
            'month' => 'dayGridMonth',
            'week'  => 'timeGridWeek',
            default => 'timeGridDay',
        };
    }

    /**
     * Current calendar anchor date as Y-m-d for FullCalendar initialDate / gotoDate.
     */
    public function getCalendarAnchorDate(): string
    {
        return sprintf(
            '%04d-%02d-%02d',
            $this->currentYear,
            $this->currentMonth,
            $this->currentDay,
        );
    }

    private function dispatchCalendarSync(): void
    {
        $this->dispatch(
            'appointments-calendar-sync',
            view: $this->getFullCalendarViewName(),
            date: $this->getCalendarAnchorDate(),
        );
    }

    /**
     * Drag-and-drop reschedule — date/time only, duration unchanged.
     * Uses raw appointment id (same as openDetail()) — not encrypted, because
     * this is an internal Livewire callback mirroring detail actions, not a
     * client-round-tripped form field like openEdit()'s encrypted token.
     */
    public function rescheduleFromCalendar(int $id, string $newDate, string $newTime): bool
    {
        try {
            $this->persistCalendarReschedule($id, $newDate, $newTime, null);
            $this->dispatch('notify', type: 'success', message: 'Appointment rescheduled.');

            return true;
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());

            return false;
        }
    }

    /**
     * Resize handle — updates date, time, and duration together.
     */
    public function resizeFromCalendar(int $id, string $newDate, string $newTime, int $newDuration): bool
    {
        try {
            $this->persistCalendarReschedule($id, $newDate, $newTime, $newDuration);
            $this->dispatch('notify', type: 'success', message: 'Appointment updated.');

            return true;
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());

            return false;
        }
    }

    /**
     * Shared persistence for calendar drag/resize — delegates to RescheduleAppointmentAction.
     */
    private function persistCalendarReschedule(
        int $id,
        string $newDate,
        string $newTime,
        ?int $newDuration,
    ): void {
        $appt = $this->repository->findForTherapist($id, $this->therapistId());

        if ($appt === null) {
            throw new \RuntimeException('Appointment not found.');
        }

        if ($appt->status !== AppointmentStatus::Scheduled) {
            throw new \RuntimeException('Only scheduled appointments can be moved on the calendar.');
        }

        $parsedDate = Carbon::createFromFormat('Y-m-d', $newDate);
        if ($parsedDate === false) {
            throw new \RuntimeException('Invalid appointment date.');
        }

        $timeNormalized = strlen($newTime) === 5 ? $newTime . ':00' : $newTime;

        if (! preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $timeNormalized)) {
            throw new \RuntimeException('Invalid appointment time.');
        }

        $duration = $newDuration ?? (int) $appt->duration;

        $data = new UpdateAppointmentData(
            appointmentId: $id,
            date:          $newDate,
            time:          $timeNormalized,
            duration:      $duration,
            type:          $appt->type,
            injuryId:      $appt->injury_id !== null ? (int) $appt->injury_id : null,
            notes:         $appt->notes,
        );

        app(RescheduleAppointmentAction::class)->execute($data, $this->therapistId());

        $this->invalidateCache(refreshCalendar: false);
    }

    // ─── LEGACY CSS-grid calendar helpers — INACTIVE (2026-07-05) ───────────
    // Superseded by getCalendarEvents() + FullCalendar overlap layout.
    // Kept for rollback and feature-test coverage; not called from Blade.

    /**
     * Returns days grid for the monthly view.
     * Each cell: ['date','day','currentMonth','isToday','appointments'].
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getMonthGrid(): array
    {
        $firstDay    = Carbon::create($this->currentYear, $this->currentMonth, 1);
        $startOfGrid = $firstDay->copy()->startOfWeek(Carbon::SUNDAY);
        $daysInMonth = $firstDay->daysInMonth;
        $today       = Carbon::now()->toDateString();

        $dotData = $this->repository->getForMonth(
            therapistId: $this->therapistId(),
            year:        $this->currentYear,
            month:       $this->currentMonth,
            status:      $this->statusFilter !== 'all' ? $this->statusFilter : null,
            patientId:   $this->toolbarSelectedPatientId > 0 ? $this->toolbarSelectedPatientId : null,
        );

        $byDate = $dotData->groupBy(
            fn ($row) => $row->date->format('Y-m-d'),
        );

        $grid       = [];
        $cursor     = $startOfGrid->copy();
        $rowsNeeded = (int) ceil(($firstDay->dayOfWeek + $daysInMonth) / 7);
        $totalCells = $rowsNeeded * 7;

        for ($i = 0; $i < $totalCells; $i++) {
            $ds        = $cursor->format('Y-m-d');
            $dayDots   = $byDate->get($ds, collect());

            $grid[] = [
                'date'         => $ds,
                'day'          => (int) $cursor->day,
                'currentMonth' => (int) $cursor->month === $this->currentMonth,
                'isToday'      => $ds === $today,
                'appointments' => $dayDots,
            ];
            $cursor->addDay();
        }

        return $grid;
    }

    /**
     * Returns 7 day columns for the weekly view with full overlap-column layout.
     * Every appointment gets its own block — none are hidden.
     * Appointments at different times appear as separate positioned blocks.
     * Appointments that genuinely overlap in time are split into side-by-side
     * columns using the same greedy algorithm as getDayAppointmentsWithColumns().
     *
     * @return array<int, array{
     *     date: string, label: string, dayNum: int, isToday: bool,
     *     positioned: array<int, array{appointment: mixed, column: int, totalColumns: int}>
     * }>
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getWeekColumnsWithPositions(): array
    {
        $date      = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
        $weekStart = $date->copy()->startOfWeek(Carbon::SUNDAY);

        $appointments = $this->repository->getForRange(
            therapistId: $this->therapistId(),
            start:       $weekStart->format('Y-m-d'),
            end:         $weekStart->copy()->addDays(6)->format('Y-m-d'),
            status:      $this->statusFilter !== 'all' ? $this->statusFilter : null,
            patientId:   $this->toolbarSelectedPatientId > 0
                             ? $this->toolbarSelectedPatientId : null,
        );

        $byDate = $appointments->groupBy(fn ($a) => $a->date->format('Y-m-d'));
        $today  = Carbon::now()->toDateString();

        $cols = [];
        for ($i = 0; $i < 7; $i++) {
            $d  = $weekStart->copy()->addDays($i);
            $ds = $d->format('Y-m-d');

            $dayAppts = $byDate->get($ds, collect())->sortBy('time')->values()->all();

            $columns    = [];
            $positioned = [];

            foreach ($dayAppts as $appt) {
                [$hh, $mm] = array_map('intval', explode(':', substr((string) $appt->time, 0, 5)));
                $startMin  = $hh * 60 + $mm;
                $endMin    = $startMin + (int) $appt->duration;

                $assigned = -1;
                foreach ($columns as $colIdx => $colEndMin) {
                    if ($startMin >= $colEndMin) {
                        $assigned         = $colIdx;
                        $columns[$colIdx] = $endMin;
                        break;
                    }
                }
                if ($assigned === -1) {
                    $assigned          = count($columns);
                    $columns[$assigned] = $endMin;
                }

                $positioned[] = [
                    'appointment' => $appt,
                    'column'      => $assigned,
                ];
            }

            $totalColumns = max(1, count($columns));

            $positioned = array_map(
                fn ($item) => array_merge($item, ['totalColumns' => $totalColumns]),
                $positioned,
            );

            $cols[] = [
                'date'       => $ds,
                'label'      => $d->format('D'),
                'dayNum'     => (int) $d->day,
                'isToday'    => $ds === $today,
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

        return $this->repository
            ->getForDate(
                therapistId: $this->therapistId(),
                date:        $date,
                status:      $this->statusFilter !== 'all' ? $this->statusFilter : null,
                patientId:   $this->toolbarSelectedPatientId > 0 ? $this->toolbarSelectedPatientId : null,
            )
            ->all();
    }

    /**
     * Lay out the day's appointments into side-by-side columns whenever the
     * same time window is double-booked. Therapists routinely overlap a
     * follow-up with a quick re-assessment, and stacking them at the same
     * `top` made every entry but the last one invisible.
     *
     * Algorithm: greedy column assignment. Each appointment is dropped into
     * the leftmost column whose previous occupant has already ended. If no
     * column is free, a new one opens. The final `totalColumns` is the
     * maximum concurrency observed across the day — the blade uses it to
     * compute `width = 100% / totalColumns` for every row, so every column
     * keeps the same width and the day grid never reflows mid-render.
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getDayAppointmentsWithColumns(): array
    {
        $appts = $this->getDayAppointments();

        if ($appts === []) {
            return [];
        }

        $columnEnds = []; // index → end-minute of the appointment currently occupying that column
        $rows       = [];

        foreach ($appts as $appt) {
            [$hh, $mm]  = array_map('intval', explode(':', substr((string) $appt->time, 0, 5)));
            $startMin   = $hh * 60 + $mm;
            $endMin     = $startMin + (int) $appt->duration;

            $assigned = -1;
            foreach ($columnEnds as $colIdx => $colEnd) {
                if ($startMin >= $colEnd) {
                    $assigned             = $colIdx;
                    $columnEnds[$colIdx]  = $endMin;
                    break;
                }
            }

            if ($assigned === -1) {
                $assigned                       = count($columnEnds);
                $columnEnds[$assigned]          = $endMin;
            }

            $rows[] = [
                'appointment' => $appt,
                'column'      => $assigned,
            ];
        }

        $totalColumns = count($columnEnds);

        return array_map(
            static fn (array $row): array => $row + ['totalColumns' => $totalColumns],
            $rows,
        );
    }

    // ─── Slide-over actions ──────────────────────────────────────────────────

    public function openSlideover(): void
    {
        $this->reset(
            'newPatient',
            'selectedPatientId',
            'selectedPatientLabel',
            'newNotes',
            'editingPatientName',
            'patientSearchResults',
        );

        $this->isEditing       = false;
        $this->editingApptId   = '';
        $this->editingInjuryId = 0;

        $this->newDate       = sprintf(
            '%04d-%02d-%02d',
            $this->currentYear,
            $this->currentMonth,
            $this->currentDay,
        );
        $this->populateNewTimeFields('09:00');
        $this->newDuration   = '45';
        $this->newType       = AppointmentType::FollowUp->value;
        $this->showSlideover = true;
    }

    /**
     * Open the slide-over with the date pre-filled to a specific day.
     *
     * Surfaces from the month grid: each `.m-cell` exposes a "+" affordance
     * that fires this method with the cell's `Y-m-d` key, so the therapist
     * can book any visible day without first navigating into the day view.
     *
     * The date is parsed defensively — Livewire payloads are client-side
     * editable, and `Carbon::createFromFormat` guarantees we never persist
     * a free-form string into `$newDate` (which is later DTO-validated as
     * `date_format:Y-m-d` on save). Bad input is silently ignored: the
     * slide-over simply doesn't open, matching the no-op behavior of an
     * untrusted client poke.
     */
    public function openSlideoverForDate(string $date): void
    {
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $date);
        } catch (Throwable) {
            return;
        }

        if ($parsed === false) {
            return;
        }

        $this->reset(
            'newPatient',
            'selectedPatientId',
            'selectedPatientLabel',
            'newNotes',
            'editingPatientName',
            'patientSearchResults',
        );

        $this->isEditing       = false;
        $this->editingApptId   = '';
        $this->editingInjuryId = 0;

        $this->newDate       = $parsed->format('Y-m-d');
        $this->populateNewTimeFields('09:00');
        $this->newDuration   = '45';
        $this->newType       = AppointmentType::FollowUp->value;
        $this->showSlideover = true;
    }

    /**
     * Open the slide-over in edit mode for an existing appointment.
     *
     * Accepts an EncryptedId-encoded string so the raw integer id never
     * round-trips through the JS snapshot. Closed / cancelled / no-show
     * appointments are clinical history — they cannot be re-opened for edit.
     */
    public function openEdit(string $encryptedId): void
    {
        $this->patientSearchResults = [];

        try {
            $apptId = EncryptedId::decode($encryptedId);
        } catch (Throwable) {
            $this->dispatch('notify', type: 'error', message: 'Appointment not found.');

            return;
        }

        $appt = $this->repository->findForTherapist($apptId, $this->therapistId());

        if ($appt === null) {
            $this->dispatch('notify', type: 'error', message: 'Appointment not found.');

            return;
        }

        // Terminal-status guard intentionally removed: a therapist may need to
        // correct date/time/notes/type on a completed or cancelled row after
        // the fact (e.g. wrong slot recorded post-session). The service layer
        // is the source of truth for ownership; status itself is never in the
        // UpdateAppointmentData payload, so this path cannot reopen a closed
        // status by accident.

        $appt->loadMissing('patient.user:id,first_name,middle_name,last_name');

        // Pre-fill the form with the existing values. Patient is intentionally
        // NOT bound to selectedPatientId — the edit form keeps patient
        // read-only because patient_id is immutable on an appointment.
        $this->newDate       = $appt->date->format('Y-m-d');
        $this->populateNewTimeFields(substr((string) $appt->time, 0, 5));
        $this->newDuration   = (string) $appt->duration;
        $this->newType       = $appt->type->value;
        $this->newNotes      = (string) ($appt->notes ?? '');

        $this->editingPatientName = $this->appointmentPatientDisplayName($appt);
        $this->editingInjuryId    = (int) ($appt->injury_id ?? 0);

        $this->isEditing     = true;
        $this->editingApptId = $encryptedId;
        $this->showSlideover = true;
    }

    public function closeSlideover(): void
    {
        $this->showSlideover        = false;
        $this->isEditing            = false;
        $this->editingApptId        = '';
        $this->editingInjuryId      = 0;
        $this->editingPatientName   = '';
        $this->newPatient           = '';
        $this->selectedPatientId    = 0;
        $this->selectedPatientLabel = '';
        $this->patientSearchResults = [];
    }

    public function resetAppointmentForm(): void
    {
        $this->resetValidation();
        $this->closeSlideover();
    }

    public function saveAppointment(): void
    {
        $this->syncNewTimeFromFields();
        $this->newPatient = trim($this->newPatient);

        $durationMin = $this->getDurationMin();
        $durationMax = $this->getDurationMax();

        // Validation rules are mode-dependent: in edit mode the patient
        // dropdown is hidden and selectedPatientId stays 0, so requiring it
        // would always fail. patient_id is intentionally immutable on update.
        $rules = [
            'newDate'         => ['required', 'date_format:Y-m-d'],
            'newTimeHour'     => ['required', 'numeric', 'min:1', 'max:12'],
            'newTimeMinute'   => ['required', 'numeric', 'min:0', 'max:59'],
            'newTimePeriod'   => ['required', 'in:AM,PM'],
            'newTime'         => ['required', 'date_format:H:i'],
            'newDuration'     => ['required', 'numeric', "min:{$durationMin}", "max:{$durationMax}"],
            'newType'         => ['required', 'in:' . implode(',', AppointmentType::values())],
            'newNotes'        => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ];

        if (! $this->isEditing) {
            $rules['newDate'][] = 'after_or_equal:today';

            if ($this->selectedPatientId > 0) {
                $rules['selectedPatientId'] = ['required', 'integer', 'min:1'];
            } else {
                $rules['newPatient'] = [
                    'required',
                    'string',
                    'min:2',
                    'max:'.AppointmentFieldGuard::GUEST_NAME_MAX,
                ];
            }
        }

        $this->validate($rules);

        try {
            if ($this->isEditing) {
                $apptId = EncryptedId::decode($this->editingApptId);

                $data = new UpdateAppointmentData(
                    appointmentId: $apptId,
                    date:          $this->newDate,
                    time:          $this->newTime . ':00',
                    duration:      (int) $this->newDuration,
                    type:          AppointmentType::from($this->newType),
                    injuryId:      $this->editingInjuryId > 0 ? $this->editingInjuryId : null,
                    notes:         blank($this->newNotes) ? null : trim($this->newNotes),
                );

                app(RescheduleAppointmentAction::class)->execute($data, $this->therapistId());

                $this->resetAppointmentForm();
                $this->invalidateCache();

                $this->dispatch('notify', type: 'success', message: 'Appointment updated.');
                $this->dispatch('close-appointment-modal');

                return;
            }

            $patientId        = null;
            $guestPatientName = null;

            if ($this->selectedPatientId > 0) {
                // Create mode — therapist can only book their own patients.
                // Defense-in-depth: the service layer also re-checks ownership
                // before persistence, but stopping it here keeps the abort
                // cheap and the audit trail clean. The lookup itself lives in
                // PatientRepository — the component never touches Eloquent.
                abort_unless(
                    app(IPatientRepository::class)
                        ->findByOwningTherapist($this->selectedPatientId, (int) auth()->id()) !== null,
                    403,
                );

                $patientId = $this->selectedPatientId;
            } else {
                $guestPatientName = trim($this->newPatient);
            }

            $data = new CreateAppointmentData(
                therapistId:      $this->therapistId(),
                patientId:        $patientId,
                guestPatientName: $guestPatientName,
                date:             $this->newDate,
                time:             $this->newTime . ':00',
                duration:         (int) $this->newDuration,
                type:             AppointmentType::from($this->newType),
                injuryId:         null,
                notes:            blank($this->newNotes) ? null : trim($this->newNotes),
            );

            app(CreateAppointmentAction::class)->execute($data);

            $this->resetAppointmentForm();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment saved.');
            $this->dispatch('close-appointment-modal');
        } catch (AppointmentNotEditableException) {
            $this->dispatch('notify', type: 'error', message: 'Cannot edit a closed appointment.');
        } catch (InvalidStatusTransitionException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    // ─── Detail-panel actions ────────────────────────────────────────────────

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

    public function getDetailAppointment()
    {
        if ($this->detailApptId === 0) {
            return null;
        }

        // Phone is opt-in on the user table (nullable) and is NOT in the
        // repository's default `getForRange`/`getForDate` projection — we
        // pull it here, on the detail modal load only, so the rest of the
        // calendar grid keeps the leaner select. The detail modal's tap-to-
        // call link reads `$detail->patient->user->phone` directly.
        return $this->repository->findForTherapist(
            $this->detailApptId,
            $this->therapistId(),
        )?->loadMissing([
            'patient.user:id,first_name,last_name,phone',
            'injury:id,user_id,title,status',
        ]);
    }

    // ─── Clinical context for the detail modal ───────────────────────────────
    // The therapist asked for a "where did we leave off" surface inside the
    // detail modal so they don't have to context-switch to the patient profile
    // before a session. Both helpers below run direct Eloquent queries from
    // the page on purpose: this is a UI presentation lookup, not a domain
    // operation, and threading it through a repository would force two new
    // cross-domain interfaces (Sessions, Appointments) for read-only
    // metadata that has no business-rule weight.

    /**
     * Most recent recorded session for the appointment's patient.
     *
     * Sessions live under Injury (FK `injury_id` → injuries.id) and Injury
     * is linked to a patient by the patient's `user_id` (NOT by patient_id —
     * that column does not exist on the injuries table in this codebase).
     * So we walk session → injury → user_id rather than chasing patient_id
     * through a join that would never resolve.
     *
     * Ordered by session_date DESC then id DESC so two sessions logged on
     * the same day still resolve to the actually-most-recent one.
     */
    private function getLastSessionForPatient(int $patientUserId): ?WorkoutSession
    {
        return WorkoutSession::query()
            ->whereHas('injury', fn ($q) => $q->where('user_id', $patientUserId))
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Returns clinical context for the currently-open detail modal:
     * - lastSession  : the most recent WorkoutSession (pain levels, date)
     * - visitNumber  : 1-indexed count of non-cancelled appointments this
     *                  patient has had with this therapist up to and
     *                  including the open one (a "First visit" pulse).
     *
     * Returns sentinel zeros when no detail is open so the blade can render
     * defensively without an extra null-check.
     *
     * @return array{lastSession: ?WorkoutSession, visitNumber: int}
     */
    public function getDetailContext(): array
    {
        if ($this->detailApptId === 0) {
            return ['lastSession' => null, 'visitNumber' => 0];
        }

        $detail = $this->getDetailAppointment();
        if ($detail === null) {
            return ['lastSession' => null, 'visitNumber' => 0];
        }

        $patientUserId = (int) ($detail->patient?->user_id ?? 0);

        $lastSession = $patientUserId > 0
            ? $this->getLastSessionForPatient($patientUserId)
            : null;

        // Visit number is computed by id ordinal, not date ordinal, because
        // appointments are typically created in chronological order and the
        // therapist's mental model is "this is the Nth booking I've made
        // for this patient". `id <= $detail->id` is the simplest stable
        // ordinal — a future-dated appointment created earlier still slots
        // ahead of a past-dated one created later, which matches how the
        // therapist remembers their own scheduling timeline.
        $visitNumber = AppointmentSchedule::query()
            ->where('therapist_id', $this->therapistId())
            ->where('patient_id', (int) $detail->patient_id)
            ->where('id', '<=', (int) $detail->id)
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
            ])
            ->count();

        return [
            'lastSession' => $lastSession,
            'visitNumber' => $visitNumber,
        ];
    }

    /**
     * Visit number for any appointment row (not just the open detail).
     * Powers the day-view "First visit" / "Visit #N" inline badges so a
     * therapist scanning the day grid can see history depth at a glance.
     *
     * Same ordinal rule as getDetailContext()'s visitNumber: count of
     * non-cancelled appointments for the same (therapist, patient) pair
     * up to and including the given appointment's id.
     */
    public function getVisitNumber(AppointmentSchedule $appt): int
    {
        return AppointmentSchedule::query()
            ->where('therapist_id', $this->therapistId())
            ->where('patient_id', (int) $appt->patient_id)
            ->where('id', '<=', (int) $appt->id)
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
            ])
            ->count();
    }

    /**
     * Total contact hours booked for the day currently rendered in the
     * day view, formatted as "5h 30m" / "45m" / "5h" / "0m".
     *
     * Cancelled appointments are excluded — the badge represents *committed*
     * therapist-chair time, and a cancelled slot is no longer committed.
     * Reuses getDayAppointments() so the calculation honors any active
     * status / patient filter the therapist has applied.
     */
    public function getDayTotalHours(): string
    {
        $totalMinutes = (int) collect($this->getDayAppointments())
            ->reject(static fn ($a): bool => $a->status === AppointmentStatus::Cancelled)
            ->sum(static fn ($a): int => (int) $a->duration);

        if ($totalMinutes === 0) {
            return '0m';
        }

        $hours   = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        if ($hours === 0) {
            return "{$minutes}m";
        }

        if ($minutes === 0) {
            return "{$hours}h";
        }

        return "{$hours}h {$minutes}m";
    }

    public function completeAppointment(int $id): void
    {
        try {
            app(CompleteAppointmentAction::class)->execute($id, $this->therapistId());

            $this->closeDetail();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment completed.');
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function cancelAppointment(int $id): void
    {
        try {
            app(CancelAppointmentAction::class)->execute($id, $this->therapistId());

            $this->closeDetail();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment cancelled.');
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function markNoShow(int $id): void
    {
        try {
            app(MarkNoShowAction::class)->execute($id, $this->therapistId());

            $this->closeDetail();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment marked as no-show.');
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    /**
     * Reverse a closed appointment back to Scheduled. Surfaces in the detail
     * modal as the "Mark scheduled" button when the current status is
     * Completed, Cancelled, or Missed — i.e. the therapist needs to undo a
     * mis-click without recreating the row. The service re-arms the
     * auto-close job because the appointment is active again.
     */
    public function rescheduleToActive(int $id): void
    {
        try {
            app(RescheduleToScheduledAction::class)->execute($id, $this->therapistId());

            $this->closeDetail();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment set to scheduled.');
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function deleteAppointment(int $id): void
    {
        try {
            app(DeleteAppointmentAction::class)->execute($id, $this->therapistId());

            $this->closeDetail();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment deleted.');
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    // ─── Cache invalidation ──────────────────────────────────────────────────
    // Called after every write so the next read of a stat card reflects truth.

    private function invalidateCache(bool $refreshCalendar = true): void
    {
        $tid = $this->therapistId();

        // Active stat-card keys.
        cache()->forget("therapist:{$tid}:appt_today_count");
        cache()->forget("therapist:{$tid}:appt_remaining_week");
        cache()->forget("therapist:{$tid}:appt_missed_week");

        // Legacy keys from the previous "this-week" tile design — forget
        // them too so a deploy mid-window can't strand a stale row in
        // shared cache (Redis/Memcached) under the old name.
        cache()->forget("therapist:{$tid}:appt_week_sessions");
        cache()->forget("therapist:{$tid}:appt_week_patients");
        cache()->forget("therapist:{$tid}:appt_week_cancelled");

        if ($refreshCalendar) {
            $this->dispatch('appointments-updated');
        }
    }

    // ─── Navigation ──────────────────────────────────────────────────────────

    public function navigatePrev(): void
    {
        if ($this->calendarView === 'month') {
            $this->currentMonth--;
            if ($this->currentMonth < 1) {
                $this->currentMonth = 12;
                $this->currentYear--;
            }
        } elseif ($this->calendarView === 'week') {
            $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->subWeek();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        } else {
            $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->subDay();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        }

        $this->dispatchCalendarSync();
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
            $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->addWeek();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        } else {
            $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)->addDay();
            $this->currentYear  = (int) $date->year;
            $this->currentMonth = (int) $date->month;
            $this->currentDay   = (int) $date->day;
        }

        $this->dispatchCalendarSync();
    }

    /**
     * Snap the calendar back to today AND drop the therapist into the day
     * view in one click. Returning to month/week on top of "Today" never
     * matched the therapist mental model — they want to see today's
     * timeline, not just the month containing it. The Alpine view tabs
     * are entangled to $calendarView, so flipping the property here
     * propagates to the UI without an extra round-trip.
     */
    public function goToday(): void
    {
        $today              = Carbon::now();
        $this->currentYear  = (int) $today->year;
        $this->currentMonth = (int) $today->month;
        $this->currentDay   = (int) $today->day;
        $this->calendarView = 'day';

        $this->dispatchCalendarSync();
    }

    public function switchToDay(int $year, int $month, int $day): void
    {
        $this->currentYear  = $year;
        $this->currentMonth = $month;
        $this->currentDay   = $day;
        $this->calendarView = 'day';

        $this->dispatchCalendarSync();
    }

    // ─── PDF export ──────────────────────────────────────────────────────────
    // Therapists asked for a printable handoff to the receptionist (and a paper
    // backup for offline scenarios). The export renders the *current* week —
    // the same Sun–Sat window the week view shows — so the surface they're
    // looking at is the surface they print.
    //
    // Auth + ownership are checked twice: the abort_unless below short-circuits
    // a missing therapist profile (defense-in-depth on top of the panel's own
    // auth gate), and the repository call goes through `therapistId()` so
    // another therapist's appointments can never leak into the PDF.
    //
    // Status filter is intentionally NOT applied — the printout is a complete
    // schedule, including cancelled rows, because the receptionist needs to
    // know which slots opened up just as much as which are booked.

    public function exportWeekSchedule(): StreamedResponse
    {
        abort_unless(
            auth()->check() && auth()->user()?->therapistProfile !== null,
            403,
        );

        $date      = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
        $weekStart = $date->copy()->startOfWeek(Carbon::SUNDAY);
        $weekEnd   = $weekStart->copy()->addDays(6);

        $appointments = $this->repository->getForRange(
            therapistId: $this->therapistId(),
            start:       $weekStart->format('Y-m-d'),
            end:         $weekEnd->format('Y-m-d'),
        );

        $byDate = $appointments->groupBy(fn ($a) => $a->date->format('Y-m-d'));

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d  = $weekStart->copy()->addDays($i);
            $ds = $d->format('Y-m-d');

            $days[] = [
                'label'        => $d->format('l, M d Y'),
                'date'         => $ds,
                'appointments' => $byDate->get($ds, collect())
                    ->sortBy('time')
                    ->values()
                    ->all(),
            ];
        }

        $weekLabel = $weekStart->format('M d') . ' – ' . $weekEnd->format('M d, Y');
        $header    = $this->buildPdfHeader($weekLabel);

        $pdf = Pdf::loadView(
            'filament.physio.appointments.week-print',
            [
                'days'          => $days,
                'therapistName' => $header['therapistName'],
                'weekLabel'     => $weekLabel,
                'header'        => $header,
            ],
        )->setPaper('A4', 'portrait');

        $filename = 'schedule-' . $weekStart->format('Y-m-d') . '.pdf';

        return response()->streamDownload(
            static fn () => print $pdf->output(),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * Daily PDF export — same Sun–Sat layout language as the week export
     * but condensed to a single day's table. Status filter is intentionally
     * NOT applied (printout is the *complete* day, cancelled rows included
     * so the receptionist sees which slots opened up).
     */
    public function exportDayPdf(): StreamedResponse
    {
        abort_unless(
            auth()->check() && auth()->user()?->therapistProfile !== null,
            403,
        );

        $date = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);

        // Phone is not in the default getForDate projection — load it for the
        // printed handoff so the receptionist has a callable number per row.
        $appointments = $this->repository
            ->getForDate(
                therapistId: $this->therapistId(),
                date:        $date->format('Y-m-d'),
            )
            ->loadMissing('patient.user:id,first_name,last_name,phone')
            ->sortBy('time')
            ->values();

        $totalMinutes = (int) $appointments
            ->reject(fn ($a): bool => $a->status === AppointmentStatus::Cancelled)
            ->sum(fn ($a): int => (int) $a->duration);

        $hours      = intdiv($totalMinutes, 60);
        $minutes    = $totalMinutes % 60;
        $hoursLabel = match (true) {
            $totalMinutes === 0     => '0m booked',
            $hours === 0            => "{$minutes}m booked",
            $minutes === 0          => "{$hours}h booked",
            default                 => "{$hours}h {$minutes}m booked",
        };

        $dayLabel = $date->format('l, F j, Y');
        $header   = $this->buildPdfHeader($dayLabel);

        $pdf = Pdf::loadView(
            'filament.physio.appointments.day-print',
            [
                'appointments'    => $appointments,
                'dayLabel'        => $dayLabel,
                'apptCount'       => $appointments->count(),
                'hoursLabel'      => $hoursLabel,
                'therapistName'   => $header['therapistName'],
                'header'          => $header,
            ],
        )->setPaper('A4', 'portrait');

        $filename = 'theralink-day-' . $date->format('Y-m-d') . '.pdf';

        return response()->streamDownload(
            static fn () => print $pdf->output(),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * Resolve the shared header payload used by every PDF export.
     *
     * Returns therapist name (trimmed), the per-PDF subtitle, and either a
     * base64-encoded logo data URI or an empty string when the logo file is
     * missing. The data URI keeps dompdf self-contained — it never has to
     * resolve a public URL during rendering, which matters for queue jobs.
     *
     * @return array{therapistName: string, subtitle: string, logoDataUri: string}
     */
    private function buildPdfHeader(string $subtitle): array
    {
        $therapistName = auth()->user()?->fullName() ?? '';

        // Logo lives at public/Images/Logo.png (case-sensitive: capital I).
        // Embed it base64 so dompdf never has to resolve a public URL during
        // rendering — keeps the export self-contained for queue jobs.
        $logoPath    = public_path('Images/Logo.png');
        $logoDataUri = '';
        if (is_string($logoPath) && file_exists($logoPath)) {
            $contents = @file_get_contents($logoPath);
            if ($contents !== false) {
                $logoDataUri = 'data:image/png;base64,' . base64_encode($contents);
            }
        }

        return [
            'therapistName' => $therapistName !== '' ? $therapistName : '—',
            'subtitle'      => $subtitle,
            'logoDataUri'   => $logoDataUri,
        ];
    }

    // ─── Blade helpers ───────────────────────────────────────────────────────

    public function getMonthName(): string
    {
        return Carbon::create($this->currentYear, $this->currentMonth, 1)->format('F');
    }

    public function getCalendarTitle(): string
    {
        if ($this->calendarView === 'month') {
            return $this->getMonthName() . ' ' . $this->currentYear;
        }

        if ($this->calendarView === 'week') {
            $date     = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
            $sunday   = $date->copy()->startOfWeek(Carbon::SUNDAY);
            $saturday = $sunday->copy()->addDays(6);

            return $sunday->format('M d') . ' – ' . $saturday->format('M d, Y');
        }

        return Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay)
            ->format('D, M d Y');
    }

    // ─── LEGACY dynamic hour grid — INACTIVE (2026-07-05) ────────────────────
    // Superseded by FullCalendar timeGrid views; kept for rollback/tests.

    /** @legacy-inactive */
    private ?array $cachedHourSlots = null;

    /**
     * Hour slots for the current calendar view, dynamically sized so every
     * appointment is visible regardless of when the therapist books.
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     *
     * Range rules:
     *  - Start: 1 hour before the earliest appointment start hour.
     *  - End:   1 hour after the latest appointment end hour.
     *  - Floor at 00:00 / ceiling at 23:00.
     *  - Always at least 8 hours wide so very tight days still feel like a grid.
     *  - With no appointments → 08:00–17:00 (matches the old static default).
     *
     * Day view uses the filtered day appointments so the range reflects
     * what's actually rendered. Week view uses an unfiltered range scan
     * across the whole Sun–Sat window so the grid doesn't shrink and clip
     * appointments just because a status / patient filter is active.
     *
     * @return array<int, string>  e.g. ['07:00', '08:00', ..., '20:00']
     */
    public function getHourSlots(): array
    {
        if ($this->cachedHourSlots !== null) {
            return $this->cachedHourSlots;
        }

        if ($this->calendarView === 'day') {
            $appts = $this->getDayAppointments();
        } else {
            $date      = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
            $weekStart = $date->copy()->startOfWeek(Carbon::SUNDAY);
            $weekEnd   = $weekStart->copy()->addDays(6);

            $appts = $this->repository->getForRange(
                therapistId: $this->therapistId(),
                start:       $weekStart->format('Y-m-d'),
                end:         $weekEnd->format('Y-m-d'),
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
            $time     = is_object($a) ? (string) $a->time : ($a['time'] ?? '08:00');
            $duration = is_object($a) ? (int) $a->duration : (int) ($a['duration'] ?? 45);
            $hh       = (int) substr($time, 0, 2);
            $mm       = (int) substr($time, 3, 2);
            $endMin   = $hh * 60 + $mm + $duration;

            return (int) ceil($endMin / 60);
        });

        $startHour = max(0, (int) $earliestHour - 1);
        $endHour   = min(23, max((int) $latestHour + 1, $startHour + 8));

        return $this->cachedHourSlots = $this->buildHourSlots($startHour, $endHour);
    }

    /**
     * Inclusive HH:00 list between two whole hours.
     *
     * @return array<int, string>
     */
    private function buildHourSlots(int $startHour, int $endHour): array
    {
        $slots = [];
        for ($h = $startHour; $h <= $endHour; $h++) {
            $slots[] = sprintf('%02d:00', $h);
        }

        return $slots;
    }

    /**
     * First hour rendered in the day/week time grid. The blade uses this
     * to position the auto-scroll target; getApptPosition() uses it to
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
     * Convert HH:MM + duration into top/height px values for absolute
     * positioning inside the day/week grid. Each hour = 56px (matches
     * .week-slot / .d-slot heights). The base hour is whatever the
     * dynamic grid resolved to — NOT a hardcoded 08:00 — so appointments
     * at 06:00 or 19:00 are positioned correctly relative to the grid
     * the blade is actually rendering. `max(0, $top)` is a safety net
     * for the rare case where an appointment somehow sits before the
     * grid start (e.g. a stale cache between view switches).
     *
     * @legacy-inactive FullCalendar replacement — do not call from new code.
     */
    public function getApptPosition(string $time, int $duration): array
    {
        [$hh, $mm]  = array_map('intval', explode(':', $time));
        $gridStart  = $this->getGridStartHour();
        $top        = ($hh - $gridStart) * 56 + (int) ($mm / 60 * 56);
        $height     = max((int) ($duration / 60 * 56), 36);

        return ['top' => max(0, $top), 'height' => $height];
    }
}
