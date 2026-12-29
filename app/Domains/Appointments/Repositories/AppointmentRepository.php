<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\DTO\AppointmentChainStatsData;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Events\AppointmentDeleting;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AppointmentRepository
{
    private readonly AppointmentStatusEventRepository $statusEvents;

    public function __construct(?AppointmentStatusEventRepository $statusEvents = null)
    {
        $this->statusEvents = $statusEvents ?? new AppointmentStatusEventRepository;
    }

    /**
     * Inclusive day span allowed for full-row hydrate via {@see getForRange()}.
     * Covers FullCalendar month padding (~42) and calendar-month PDF export (31).
     */
    public const int MAX_RANGE_DAYS = 62;

    /**
     * Lightweight payload for the month-view calendar dots.
     * Returns one row per (date, status) pair with an aggregate count —
     * no eager loads, no patient/injury joins.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForMonth(
        int $therapistId,
        int $year,
        int $month,
        ?string $status = null,
        ?int $patientId = null,
        ?string $locationType = null,
        ?string $guestName = null,
    ): Collection {
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        return AppointmentSchedule::query()
            ->select('date', 'status', DB::raw('count(*) as total'))
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$start, $end])
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($patientId !== null, fn ($q) => $q->where('patient_id', $patientId))
            ->when($guestName !== null, fn ($q) => $q->where('guest_patient_name', $guestName))
            ->when($locationType !== null, fn ($q) => $q->where('location_type', $locationType))
            ->groupBy('date', 'status')
            ->get();
    }

    /**
     * Full appointments inside an inclusive [$start, $end] range with
     * patient name and injury title eager-loaded for the week/month grid.
     *
     * Range is capped at {@see self::MAX_RANGE_DAYS} (calendar month export +
     * FullCalendar month padding). Callers needing longer spans must aggregate
     * or page — do not hydrate a year of rows into PHP.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForRange(
        int $therapistId,
        string $start,
        string $end,
        ?string $status = null,
        ?int $patientId = null,
        ?string $locationType = null,
        ?string $guestName = null,
        ?string $source = null,
    ): Collection {
        $this->assertRangeWithinMaxDays($start, $end);

        return AppointmentSchedule::query()
            ->select('appointment_schedules.*')
            ->with([
                'patient.user:id,first_name,last_name,phone',
                'injury:id,title',
                'therapistLocation' => static fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->where('appointment_schedules.therapist_id', $therapistId)
            ->whereBetween('appointment_schedules.date', [$start, $end])
            ->when($status !== null, fn ($q) => $q->where('appointment_schedules.status', $status))
            ->when($patientId !== null, fn ($q) => $q->where('appointment_schedules.patient_id', $patientId))
            ->when($guestName !== null, fn ($q) => $q->where('appointment_schedules.guest_patient_name', $guestName))
            ->when($locationType !== null, fn ($q) => $q->where('appointment_schedules.location_type', $locationType))
            ->when($source !== null, fn ($q) => $q->where('appointment_schedules.source', $source))
            ->orderBy('appointment_schedules.date')
            ->orderBy('appointment_schedules.time')
            ->get();
    }

    /**
     * Full appointments for a single date with eager-loaded patient
     * name and injury title for the day grid.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForDate(
        int $therapistId,
        string $date,
        ?string $status = null,
        ?int $patientId = null,
        ?string $locationType = null,
        ?string $guestName = null,
    ): Collection {
        return AppointmentSchedule::query()
            ->select('appointment_schedules.*')
            ->with([
                'patient.user:id,first_name,last_name,phone',
                'injury:id,title',
                'therapistLocation' => static fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->where('appointment_schedules.therapist_id', $therapistId)
            ->whereDate('appointment_schedules.date', $date)
            ->when($status !== null, fn ($q) => $q->where('appointment_schedules.status', $status))
            ->when($patientId !== null, fn ($q) => $q->where('appointment_schedules.patient_id', $patientId))
            ->when($guestName !== null, fn ($q) => $q->where('appointment_schedules.guest_patient_name', $guestName))
            ->when($locationType !== null, fn ($q) => $q->where('appointment_schedules.location_type', $locationType))
            ->orderBy('appointment_schedules.time')
            ->get();
    }

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function listForPatient(int $therapistId, int $patientId): Collection
    {
        return AppointmentSchedule::query()
            ->select('appointment_schedules.*')
            ->with([
                'patient.user',
                'injury:id,title',
                'therapistLocation' => static fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->where('appointment_schedules.therapist_id', $therapistId)
            ->where('appointment_schedules.patient_id', $patientId)
            ->orderByDesc('appointment_schedules.date')
            ->orderByDesc('appointment_schedules.time')
            ->orderByDesc('appointment_schedules.id')
            ->get();
    }

    /** The patient's next scheduled visit that has not started yet (the patient list shows the same one). */
    public function nextForPatient(int $patientId): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->where('patient_id', $patientId)
            ->upcoming()
            ->first();
    }

    /**
     * The physio profile's "Next visit": the patient's first visit dated today or later that is not
     * cancelled, whatever its time or other status (a visit completed earlier today still counts).
     * Unlike {@see nextForPatient()}, which only takes scheduled visits that have not started.
     */
    public function nextNonCancelledForPatient(int $patientId, ?string $today = null): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->where('patient_id', $patientId)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereDate('date', '>=', $today ?? now()->toDateString())
            ->orderBy('date')
            ->orderBy('time')
            ->first();
    }

    /**
     * Distinct walk-in names the therapist has booked, matching $term.
     * Walk-ins have no patient row, so they can only be filtered by the
     * free-text name stored on the appointment itself.
     *
     * @return list<string>
     */
    public function searchGuestNames(int $therapistId, string $term, int $limit = 5): array
    {
        // Every word must appear in the name, in any order, like the patient file search.
        $words = preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->whereNotNull('guest_patient_name')
            ->where(function ($query) use ($words): void {
                foreach ($words as $word) {
                    $query->where('guest_patient_name', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $word).'%');
                }
            })
            ->distinct()
            ->orderBy('guest_patient_name')
            ->limit($limit)
            ->pluck('guest_patient_name')
            ->map(fn ($name): string => (string) $name)
            ->values()
            ->all();
    }

    /**
     * Locate an appointment by id scoped to its owning therapist.
     * Returns null for not found OR wrong therapist — callers must
     * treat both the same way. Never aborts; never throws.
     */
    /**
     * findForTherapist() with the row locked for the rest of the caller's transaction.
     */
    public function lockForTherapist(int $id, int $therapistId): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->with([
                'patient.user',
                'injury',
                'therapistLocation' => static fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->whereKey($id)
            ->where('therapist_id', $therapistId)
            ->lockForUpdate()
            ->first();
    }

    public function findForTherapist(int $id, int $therapistId): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->with([
                'patient.user',
                'injury',
                'therapistLocation' => static fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->whereKey($id)
            ->where('therapist_id', $therapistId)
            ->first();
    }

    /**
     * Persist a new appointment row. Status is force-set to
     * AppointmentStatus::Scheduled and workout_session_id to null —
     * the repository is the last defense against dirty inputs here.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AppointmentSchedule
    {
        $data['status'] = AppointmentStatus::Scheduled->value;
        $data['workout_session_id'] = null;
        $data['source'] = $data['source'] ?? AppointmentSource::Manual->value;

        return AppointmentSchedule::query()->create($data);
    }

    /**
     * Update mutable fields on an existing appointment.
     * Status, therapist_id, workout_session_id, timezone and source are stripped —
     * each has its own dedicated mutation path. patient_id may be
     * rewritten when the service explicitly reassigns the booking.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data): AppointmentSchedule
    {
        unset(
            $data['status'],
            $data['therapist_id'],
            $data['workout_session_id'],
            $data['timezone'],
            $data['source'],
        );

        $appointment = AppointmentSchedule::query()->findOrFail($id);
        $appointment->update($data);

        return $appointment->fresh();
    }

    /**
     * Persist a status transition. Stores the backed string value of
     * the enum — never the enum itself. The service layer is
     * responsible for verifying the transition is legal first.
     *
     * Every status write goes through here, so it also records who set it in
     * appointment_status_events. Saved
     * through the model (not a builder update) so model observers fire —
     * the analytics caches are invalidated on every transition.
     */
    public function updateStatus(
        int $id,
        AppointmentStatus $status,
        AppointmentStatusSource $source,
        ?int $actorId = null,
    ): void {
        DB::transaction(function () use ($id, $status, $source, $actorId): void {
            $appointment = AppointmentSchedule::query()->lockForUpdate()->find($id);

            if ($appointment === null) {
                return;
            }

            $this->applyStatus($appointment, $status, $source, $actorId);
        });
    }

    /**
     * A user's status change (therapist or patient), checked again under the row lock: the
     * caller's check read the row before the lock, so a concurrent change (another tab, the auto
     * close job) may have moved it since. An illegal move from the status the row really has now
     * throws, and nothing is written. Clearing the close job happens in the same write.
     *
     * @throws InvalidStatusTransitionException
     */
    public function transitionStatus(
        int $id,
        AppointmentStatus $status,
        AppointmentStatusSource $source,
        ?int $actorId = null,
        bool $clearCloseJob = false,
    ): void {
        DB::transaction(function () use ($id, $status, $source, $actorId, $clearCloseJob): void {
            $appointment = AppointmentSchedule::query()->lockForUpdate()->find($id);

            if ($appointment === null) {
                return;
            }

            if (! $appointment->status->canTransitionTo($status)) {
                throw new InvalidStatusTransitionException(sprintf(
                    'Cannot transition appointment from %s to %s.',
                    $appointment->status->value,
                    $status->value,
                ));
            }

            if ($clearCloseJob) {
                $appointment->close_job_id = null;
            }

            $this->applyStatus($appointment, $status, $source, $actorId);
        });
    }

    /**
     * Auto close: Scheduled → Completed by the system, decided under the row lock.
     * The end-time job and the backstop sweep both close through here, so whichever
     * runs second sees Completed and skips: no second write, no duplicate status event.
     * $stillDue sees the locked row and can veto (token superseded, end moved).
     *
     * @param  Closure(AppointmentSchedule): bool  $stillDue
     */
    public function completeIfScheduled(int $id, Closure $stillDue): bool
    {
        return DB::transaction(function () use ($id, $stillDue): bool {
            $appointment = AppointmentSchedule::query()->lockForUpdate()->find($id);

            if ($appointment === null
                || $appointment->status !== AppointmentStatus::Scheduled
                || ! $stillDue($appointment)) {
                return false;
            }

            $appointment->close_job_id = null;
            $this->applyStatus($appointment, AppointmentStatus::Completed, AppointmentStatusSource::System, null);

            return true;
        });
    }

    /**
     * Scheduled rows with `date` in [$from, $to] (open start when $from is null), in id
     * chunks. Safe while $each changes their status: chunkById pages by id, not offset.
     *
     * @param  Closure(AppointmentSchedule): void  $each
     */
    public function eachScheduledBetweenDates(?string $from, string $to, int $batchSize, Closure $each): void
    {
        AppointmentSchedule::query()
            ->where('status', AppointmentStatus::Scheduled->value)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', $from))
            ->where('date', '<=', $to)
            ->chunkById($batchSize, function (Collection $rows) use ($each): void {
                $rows->each($each);
            });
    }

    /**
     * Must run inside the caller's transaction, on a row it holds locked.
     */
    private function applyStatus(
        AppointmentSchedule $appointment,
        AppointmentStatus $status,
        AppointmentStatusSource $source,
        ?int $actorId,
    ): void {
        $from = $appointment->status;

        $appointment->forceFill([
            'status' => $status->value,
        ])->save();

        $this->statusEvents->record($appointment, $from, $status, $source, $actorId);

        $id = (int) $appointment->id;
        $therapistId = (int) $appointment->therapist_id;
        // The status is already committed. A listener that cannot even be built must not turn a
        // finished status change (calendar drag, no show, auto close, cancel) into an error.
        DB::afterCommit(function () use ($id, $therapistId, $from, $status, $source, $actorId): void {
            try {
                AppointmentStatusChanged::dispatch($id, $therapistId, $from, $status, $source, $actorId);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Record the initial status of a freshly created appointment.
     */
    public function recordInitialStatus(
        AppointmentSchedule $appointment,
        AppointmentStatusSource $source,
        ?int $actorId,
    ): void {
        $this->statusEvents->record($appointment, null, $appointment->status, $source, $actorId);
    }

    public function updateCloseJobId(int $id, ?string $jobId): void
    {
        AppointmentSchedule::query()
            ->whereKey($id)
            ->update(['close_job_id' => $jobId]);
    }

    /**
     * Hard-delete an appointment row. No soft delete is used.
     * A final "deleted" status event is written first so the history
     * survives the row. Deleted through the model so the `deleted`
     * observers fire.
     */
    public function delete(int $id, AppointmentStatusSource $source, ?int $actorId = null): void
    {
        DB::transaction(function () use ($id, $source, $actorId): void {
            $appointment = AppointmentSchedule::query()->lockForUpdate()->find($id);

            if ($appointment === null) {
                return;
            }

            $this->statusEvents->record(
                $appointment,
                $appointment->status,
                AppointmentStatusEvent::DELETED,
                $source,
                $actorId,
            );

            // Inside the transaction, before the row goes: rows of other domains that the delete removes
            // with it (foreign key cascades) can still be read and recorded, and roll back with it.
            AppointmentDeleting::dispatch((int) $appointment->id, (int) $appointment->therapist_id, $source, $actorId);

            $appointment->delete();
        });
    }

    /**
     * Appointments held in the inclusive [$start, $end] date window: past
     * appointments that were not cancelled or marked missed.
     */
    public function countHeldInRange(int $therapistId, string $start, string $end): int
    {
        $today = now()->toDateString();

        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$start, $end])
            ->whereDate('date', '<=', $today)
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
                AppointmentStatus::Missed->value,
            ])
            ->count();
    }

    public function countByStatusForWeek(
        int $therapistId,
        AppointmentStatus $status,
        string $start,
        string $end
    ): int {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->where('status', $status->value)
            ->whereBetween('date', [$start, $end])
            ->count();
    }

    /**
     * Stat-card count: every appointment on $date for $therapistId,
     * regardless of status — matches the day-view header total when
     * statusFilter is "all" and the calendar is pinned to that date.
     */
    public function countForDate(int $therapistId, string $date): int
    {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->whereDate('date', $date)
            ->count();
    }

    /**
     * Stat-card count: appointments inside the inclusive [$start, $end]
     * window, optionally narrowed to a single status. Used by the
     * "remaining this week" tile (today → Sunday, status 'scheduled')
     * — passing null for $status drops the status filter entirely.
     */
    public function countForRange(
        int $therapistId,
        string $start,
        string $end,
        ?string $status = null,
    ): int {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$start, $end])
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();
    }

    public function statusCountsForPatient(
        int $therapistId,
        int $patientId,
        ?string $from,
        ?string $to,
        string $localNow,
    ): AppointmentChainStatsData {
        $rows = AppointmentSchedule::query()
            ->toBase()
            ->selectRaw(
                'status, count(*) as total, count(*) filter (where status = ? and (date + time) > ?::timestamp) as upcoming',
                [AppointmentStatus::Scheduled->value, $localNow],
            )
            ->where('therapist_id', $therapistId)
            ->where('patient_id', $patientId)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('date', '<=', $to))
            ->groupBy('status')
            ->get();

        $count = static fn (AppointmentStatus $status): int => (int) ($rows->firstWhere('status', $status->value)->total ?? 0);

        return new AppointmentChainStatsData(
            total: (int) $rows->sum('total'),
            completed: $count(AppointmentStatus::Completed),
            cancelled: $count(AppointmentStatus::Cancelled),
            missed: $count(AppointmentStatus::Missed),
            upcoming: (int) $rows->sum('upcoming'),
        );
    }

    public function visitNumberFor(
        int $therapistId,
        int $appointmentId,
        ?int $patientId,
    ): int {
        if ($patientId === null || $patientId <= 0) {
            return 0;
        }

        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->where('patient_id', $patientId)
            ->where('id', '<=', $appointmentId)
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
            ])
            ->count();
    }

    private function assertRangeWithinMaxDays(string $start, string $end): void
    {
        $startDate = Carbon::parse($start)->startOfDay();
        $endDate = Carbon::parse($end)->startOfDay();

        if ($endDate->lt($startDate)) {
            throw new InvalidArgumentException('Appointment range end must be on or after start.');
        }

        $inclusiveDays = $startDate->diffInDays($endDate) + 1;

        if ($inclusiveDays > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException(
                'Appointment range cannot exceed '.self::MAX_RANGE_DAYS.' days (got '.$inclusiveDays.').',
            );
        }
    }
}
