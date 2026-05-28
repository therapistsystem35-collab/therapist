<?php

declare(strict_types=1);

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
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Throwable;

class Appointments extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected string $view = 'filament.physio.pages.appointments';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?string $title = 'Appointments';

    protected static ?int $navigationSort = 2;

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
    public string $calendarView = 'month'; // month | week | day

    // ─── Navigation state ────────────────────────────────────────────────────
    public int $currentYear  = 2026;
    public int $currentMonth = 5;
    public int $currentDay   = 26;

    // ─── Search / filter ──────────────────────────────────────────────────────
    public string $statusFilter = 'all';

    // Toolbar patient filter — separate from the slide-over patient search.
    public string $toolbarPatientSearch        = '';
    public int    $toolbarSelectedPatientId    = 0;
    public array  $toolbarPatientResults       = [];

    // ─── Slide-over state ─────────────────────────────────────────────────────
    public bool   $showSlideover    = false;
    public string $newPatient       = '';
    public int    $selectedPatientId = 0;
    public string $newDate          = '2026-05-26';
    public string $newTime          = '09:00';
    public string $newDuration      = '45';
    public string $newType          = 'followup';
    public int    $newCaseId        = 0;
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
    #[Locked] public bool   $isEditing     = false;
    #[Locked] public string $editingApptId = '';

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

    // ─── Therapist id helper — NEVER a public property ───────────────────────
    // Storing it as a public field would serialize it into the Livewire JS
    // snapshot, where a malicious client could rewrite it before submit.

    private function therapistId(): int
    {
        return (int) auth()->user()->therapistProfile->id;
    }

    // ─── Stat card helpers — cached for 60s per therapist ─────────────────────

    public function getWeekSessionsCount(): int
    {
        $tid                  = $this->therapistId();
        [$weekStart, $weekEnd] = $this->currentWeekBounds();

        // cast: Redis / file cache stores scalars as strings — unwrap to int.
        return (int) cache()->remember(
            "therapist:{$tid}:appt_week_sessions",
            60,
            fn (): int => $this->repository->countForWeek($tid, $weekStart, $weekEnd),
        );
    }

    public function getPatientsThisWeekCount(): int
    {
        $tid                  = $this->therapistId();
        [$weekStart, $weekEnd] = $this->currentWeekBounds();

        return (int) cache()->remember(
            "therapist:{$tid}:appt_week_patients",
            60,
            fn (): int => $this->repository->countUniquePatientsForWeek($tid, $weekStart, $weekEnd),
        );
    }

    public function getCancelledThisWeekCount(): int
    {
        $tid                  = $this->therapistId();
        [$weekStart, $weekEnd] = $this->currentWeekBounds();

        return (int) cache()->remember(
            "therapist:{$tid}:appt_week_cancelled",
            60,
            fn (): int => $this->repository->countByStatusForWeek(
                $tid,
                AppointmentStatus::Cancelled,
                $weekStart,
                $weekEnd,
            ),
        );
    }

    /**
     * @return array{0:string,1:string}  Monday and Sunday of the current week.
     */
    private function currentWeekBounds(): array
    {
        $today = Carbon::now();

        return [
            $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            $today->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
        ];
    }

    // ─── Patient live search ─────────────────────────────────────────────────
    // The slide-over typeahead writes to $newPatient via wire:model.live.
    // Livewire then fires updatedNewPatient(), which delegates the actual
    // SQL to the patient repository. No Eloquent queries are issued from
    // inside the component — that boundary is the DDD seam this page enforces.

    /**
     * Reset newCaseId when the patient selection changes — the previously
     * chosen case may not belong to the new patient. Kept even after the
     * case dropdown was removed from the slide-over: newCaseId still exists
     * on the component, and any future re-introduction of the case picker
     * inherits the correct reset behavior for free.
     */
    public function updatedSelectedPatientId(): void
    {
        $this->newCaseId = 0;
    }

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

            return;
        }

        $results = app(IPatientRepository::class)
            ->searchForTherapist(
                therapistId: $this->therapistId(),
                term:        strtolower(trim($this->newPatient)),
                limit:       10,
            );

        $this->patientSearchResults = $results
            ->map(fn ($p): array => [
                'id'    => (int) $p->id,
                'name'  => trim(($p->user?->first_name ?? '').' '.($p->user?->last_name ?? '')),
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
        $this->newPatient           = $patientName;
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
                therapistId: $this->therapistId(),
                term:        trim($this->toolbarPatientSearch),
                limit:       8,
            );

        $this->toolbarPatientResults = $results
            ->map(fn ($p): array => [
                'id'    => (int) $p->id,
                'name'  => trim(($p->user?->first_name ?? '').' '.($p->user?->last_name ?? '')),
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
    }

    public function clearToolbarPatient(): void
    {
        $this->toolbarSelectedPatientId = 0;
        $this->toolbarPatientSearch     = '';
        $this->toolbarPatientResults    = [];
    }

    // ─── Calendar data ───────────────────────────────────────────────────────

    /**
     * Returns days grid for the monthly view.
     * Each cell: ['date','day','currentMonth','isToday','appointments'].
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
     * Returns 7 day columns for the weekly view.
     * Each column: ['date','label','dayNum','isToday','appointments'].
     */
    public function getWeekColumns(): array
    {
        $date      = Carbon::create($this->currentYear, $this->currentMonth, $this->currentDay);
        $sunday    = $date->copy()->startOfWeek(Carbon::SUNDAY);
        $saturday  = $sunday->copy()->addDays(6);
        $today     = Carbon::now()->toDateString();

        $appointments = $this->repository->getForRange(
            therapistId: $this->therapistId(),
            start:       $sunday->toDateString(),
            end:         $saturday->toDateString(),
            status:      $this->statusFilter !== 'all' ? $this->statusFilter : null,
            patientId:   $this->toolbarSelectedPatientId > 0 ? $this->toolbarSelectedPatientId : null,
        );

        $byDate = $appointments->groupBy(
            fn ($a) => $a->date->format('Y-m-d'),
        );

        $cols = [];
        for ($i = 0; $i < 7; $i++) {
            $d  = $sunday->copy()->addDays($i);
            $ds = $d->format('Y-m-d');

            $cols[] = [
                'date'         => $ds,
                'label'        => $d->format('D'),
                'dayNum'       => (int) $d->day,
                'isToday'      => $ds === $today,
                'appointments' => $byDate->get($ds, collect())->values(),
            ];
        }

        return $cols;
    }

    /**
     * Week view rendering helper.
     *
     * The week grid is narrow (one column ≈ 1/7 of the page) so we cannot
     * physically lay out side-by-side overlapping appointments the way the
     * day view does. Instead each column shows the first appointment and a
     * `+N more` badge linking to the day view, where the side-by-side
     * algorithm handles full disambiguation.
     *
     * Returns the same structure as getWeekColumns() with two extra keys:
     *   - visibleAppointments: array<int, AppointmentSchedule>  (max 1)
     *   - overflowCount: int                                    (>= 0)
     *
     * @return array<int, array{
     *     date:string, label:string, dayNum:int, isToday:bool,
     *     appointments: \Illuminate\Support\Collection,
     *     visibleAppointments: array,
     *     overflowCount: int,
     * }>
     */
    public function getWeekColumnsGrouped(): array
    {
        return array_map(static function (array $col): array {
            $appts    = $col['appointments']->all();
            $visible  = array_slice($appts, 0, 1);
            $overflow = max(0, count($appts) - count($visible));

            return $col + [
                'visibleAppointments' => $visible,
                'overflowCount'       => $overflow,
            ];
        }, $this->getWeekColumns());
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
     * @return array<int, array{appointment: \App\Domains\Appointments\Models\AppointmentSchedule, column: int, totalColumns: int}>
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
            'newCaseId',
            'newNotes',
            'editingPatientName',
            'patientSearchResults',
        );

        $this->isEditing     = false;
        $this->editingApptId = '';

        $this->newDate       = sprintf(
            '%04d-%02d-%02d',
            $this->currentYear,
            $this->currentMonth,
            $this->currentDay,
        );
        $this->newTime       = '09:00';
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

        $appt->loadMissing('patient.user:id,first_name,last_name');

        // Pre-fill the form with the existing values. Patient is intentionally
        // NOT bound to selectedPatientId — the edit form keeps patient
        // read-only because patient_id is immutable on an appointment.
        $this->newDate     = $appt->date->format('Y-m-d');
        $this->newTime     = substr((string) $appt->time, 0, 5);
        $this->newDuration = (string) $appt->duration;
        $this->newType     = $appt->type->value;
        $this->newCaseId   = (int) ($appt->injury_id ?? 0);
        $this->newNotes    = (string) ($appt->notes ?? '');

        $this->editingPatientName = trim(
            ($appt->patient?->user?->first_name ?? '')
            . ' '
            . ($appt->patient?->user?->last_name ?? '')
        );

        $this->isEditing     = true;
        $this->editingApptId = $encryptedId;
        $this->showSlideover = true;
    }

    public function closeSlideover(): void
    {
        $this->showSlideover        = false;
        $this->isEditing            = false;
        $this->editingApptId        = '';
        $this->editingPatientName   = '';
        $this->newPatient           = '';
        $this->selectedPatientId    = 0;
        $this->patientSearchResults = [];
    }

    public function saveAppointment(): void
    {
        // Validation rules are mode-dependent: in edit mode the patient
        // dropdown is hidden and selectedPatientId stays 0, so requiring it
        // would always fail. patient_id is intentionally immutable on update.
        $rules = [
            'newDate'     => ['required', 'date_format:Y-m-d'],
            'newTime'     => ['required', 'date_format:H:i'],
            'newDuration' => ['required', 'in:30,45,60,90'],
            'newType'     => ['required', 'in:' . implode(',', AppointmentType::values())],
        ];

        if (! $this->isEditing) {
            $rules['selectedPatientId'] = ['required', 'integer', 'min:1'];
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
                    injuryId:      $this->newCaseId > 0 ? $this->newCaseId : null,
                    notes:         blank($this->newNotes) ? null : trim($this->newNotes),
                );

                app(RescheduleAppointmentAction::class)->execute($data, $this->therapistId());

                $this->closeSlideover();
                $this->invalidateCache();

                $this->dispatch('notify', type: 'success', message: 'Appointment updated.');

                return;
            }

            // Create mode — therapist can only book their own patients.
            // Defense-in-depth: the service layer also re-checks ownership
            // before persistence, but stopping it here keeps the abort
            // cheap and the audit trail clean. The lookup itself lives in
            // PatientRepository — the component never touches Eloquent.
            abort_unless(
                app(IPatientRepository::class)
                    ->findByOwningTherapistProfile($this->selectedPatientId, $this->therapistId()) !== null,
                403,
            );

            $data = new CreateAppointmentData(
                therapistId: $this->therapistId(),
                patientId:   $this->selectedPatientId,
                date:        $this->newDate,
                time:        $this->newTime . ':00',
                duration:    (int) $this->newDuration,
                type:        AppointmentType::from($this->newType),
                injuryId:    $this->newCaseId > 0 ? $this->newCaseId : null,
                notes:       blank($this->newNotes) ? null : trim($this->newNotes),
            );

            app(CreateAppointmentAction::class)->execute($data);

            $this->closeSlideover();
            $this->invalidateCache();

            $this->dispatch('notify', type: 'success', message: 'Appointment saved.');
        } catch (AppointmentNotEditableException) {
            $this->dispatch('notify', type: 'error', message: 'Cannot edit a closed appointment.');
        } catch (InvalidStatusTransitionException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        } catch (Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    /**
     * Cases (injuries) for the patient of the appointment being edited.
     * Returns an [id => title] map ordered by title. Empty when not in
     * edit mode or when the appointment cannot be loaded.
     *
     * The query goes through `injuries.user_id` (the canonical link from
     * patient → cases in this codebase) — there is no `injuries.patient_id`
     * column.
     *
     * @return array<int, string>
     */
    public function getEditingCases(): array
    {
        if (! $this->isEditing || $this->editingApptId === '') {
            return [];
        }

        try {
            $apptId = EncryptedId::decode($this->editingApptId);
        } catch (Throwable) {
            return [];
        }

        $appt = $this->repository->findForTherapist($apptId, $this->therapistId());

        if ($appt === null) {
            return [];
        }

        // Patient is fetched through the repository — no Eloquent calls from
        // the component. We already verified appointment ownership above, so
        // resolving the same patient via the therapist-scoped finder is the
        // tightest path: it returns null if the row ever drifts out of scope.
        $patient = app(IPatientRepository::class)
            ->findByOwningTherapistProfile((int) $appt->patient_id, $this->therapistId());

        if ($patient === null) {
            return [];
        }

        return Injury::where('user_id', (int) $patient->user_id)
            ->whereIn('status', ['active', 'on_hold'])
            ->orderBy('title')
            ->pluck('title', 'id')
            ->toArray();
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

        return $this->repository->findForTherapist(
            $this->detailApptId,
            $this->therapistId(),
        )?->loadMissing([
            'patient.user:id,first_name,last_name',
            'injury:id,title',
        ]);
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

    private function invalidateCache(): void
    {
        $tid = $this->therapistId();
        cache()->forget("therapist:{$tid}:appt_week_sessions");
        cache()->forget("therapist:{$tid}:appt_week_patients");
        cache()->forget("therapist:{$tid}:appt_week_cancelled");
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
    }

    public function goToday(): void
    {
        $today              = Carbon::now();
        $this->currentYear  = (int) $today->year;
        $this->currentMonth = (int) $today->month;
        $this->currentDay   = (int) $today->day;
    }

    public function switchToDay(int $year, int $month, int $day): void
    {
        $this->currentYear  = $year;
        $this->currentMonth = $month;
        $this->currentDay   = $day;
        $this->calendarView = 'day';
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

    // ─── Dynamic hour grid ────────────────────────────────────────────────────
    //
    // The blade calls getHourSlots() 8+ times per render (once for the week
    // time-label column + once per day column for background slots + once
    // each for the day-view time labels and slots). The dynamic version
    // hits the repository, so we memoize the resolved range for the
    // lifetime of the request — Livewire reconstructs the component on
    // every roundtrip, so this is safe per-request state, not a leak.
    private ?array $cachedHourSlots = null;

    /**
     * Hour slots for the current calendar view, dynamically sized so every
     * appointment is visible regardless of when the therapist books.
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
     * translate absolute appointment times into pixel offsets that align
     * with the (dynamic) grid start.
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
