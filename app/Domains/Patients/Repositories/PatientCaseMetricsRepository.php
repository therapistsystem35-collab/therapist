<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\Concerns\ConstrainsPatientOpenCases;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PatientCaseMetricsRepository
{
    use ConstrainsPatientOpenCases;

    /** Days without activity after which an open case counts as lapsed. */
    public const int LAPSED_AFTER_DAYS = 30;

    /**
     * Soft cap for the monthly neglected-cases mail job (batch-only path).
     * UI must use {@see findPendingFollowUpsForTherapist()} with a small limit.
     */
    public const int BATCH_PENDING_FOLLOW_UPS_MAX = 1_000;

    /**
     * TTL (seconds) for the per-therapist open/closed case count cache.
     *
     * Intentionally short — correctness over performance at this scale.
     * Cache is also busted explicitly on create/deactivate/reactivate/unlink.
     * The TTL is just a safety net in case an invalidation path is forgotten.
     */
    public const ACTIVE_COUNT_TTL_SECONDS = 60;

    /**
     * Cache key for the per-therapist open case count.
     *
     * Shared between this repository (which writes the cache) and
     * PatientService / UnlinkPatientFromTherapistAction (which bust it
     * on mutation). Always use this helper — never inline the key.
     */
    public static function openCaseCountKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:open_case_count";
    }

    public static function closedCaseCountKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:closed_case_count";
    }

    public function dailyCreatedSeriesForTherapist(int $therapistUserId, Carbon $from, Carbon $to): array
    {
        $rows = Patient::query()
            ->withTrashed()
            ->where('therapist_id', $therapistUserId)
            ->whereBetween(DB::raw('DATE(created_at)'), [$from->toDateString(), $to->toDateString()])
            ->selectRaw('DATE(created_at) AS activity_date, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('activity_date')
            ->get();

        $indexed = [];

        foreach ($rows as $row) {
            $indexed[Carbon::parse((string) $row->activity_date)->toDateString()] = (int) $row->total;
        }

        return $indexed;
    }

    /**
     * Oldest lapsed open cases for one therapist (per case), see
     * {@see lapsedCasesQuery()} for the definition. UI callers pass a small
     * limit (dashboard fetches 6, shows 5).
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findPendingFollowUpsForTherapist(
        int $therapistUserId,
        int $limit = 6,
    ): SupportCollection {
        return $this->mapLapsedCases($this->orderedLapsedCases($therapistUserId, max(1, $limit)));
    }

    /**
     * Lapsed cases for the monthly neglected-cases mail job only.
     *
     * Do not call from Filament / Livewire / HTTP controllers — use
     * {@see findPendingFollowUpsForTherapist()} with an explicit limit for UI.
     * Soft-capped so a pathological therapist caseload cannot blow mail/Excel memory.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findAllPendingFollowUpsForTherapist(int $therapistUserId): SupportCollection
    {
        return $this->mapLapsedCases(
            $this->orderedLapsedCases($therapistUserId, self::BATCH_PENDING_FOLLOW_UPS_MAX),
        );
    }

    /**
     * Patients mid-treatment with nothing booked: at least one open case
     * (see {@see openCaseActivityQuery()}) and no scheduled appointment with
     * this therapist dated today or later. Longest since last activity first;
     * null limit = unbounded.
     *
     * The one named-patient list on the Analysis page. A second, near
     * identical rollup of {@see lapsedCasesQuery()} ("inactive patients") was
     * removed — it returned the same patients in the same order. The per-case
     * lapsed list below is still its own thing: the dashboard, the daily
     * briefing and the monthly neglected-cases mail act on cases, not
     * patients, and flag them on the 30-day window rather than on whether
     * anything is booked.
     *
     * @return list<array{
     *     patient_id: int,
     *     full_name: string,
     *     initials: string,
     *     file_no: string|null,
     *     phone: string|null,
     *     last_session_date: string|null,
     *     days_inactive: int,
     *     open_cases_count: int,
     * }>
     */
    public function findUnbookedOpenCasePatientsForTherapist(int $therapistUserId, ?int $limit = null): array
    {
        return $this->mapPatientRollup(
            $this->limitRollup($this->unbookedPatientsQuery($therapistUserId), $limit),
        );
    }

    public function countUnbookedOpenCasePatientsForTherapist(int $therapistUserId): int
    {
        return DB::query()->fromSub($this->unbookedPatientsQuery($therapistUserId), 'unbooked')->count();
    }

    private function unbookedPatientsQuery(int $therapistUserId): QueryBuilder
    {
        $today = Carbon::today()->toDateString();

        $cases = DB::query()
            ->fromSub($this->openCaseActivityQuery($therapistUserId), 'open_case_activity')
            ->select('open_case_activity.*')
            ->whereNotExists(function ($query) use ($therapistUserId, $today): void {
                $query->selectRaw('1')
                    ->from('appointment_schedules AS upcoming')
                    ->whereColumn('upcoming.patient_id', 'open_case_activity.patient_id')
                    ->where('upcoming.therapist_id', $therapistUserId)
                    ->where('upcoming.status', AppointmentStatus::Scheduled->value)
                    ->where('upcoming.date', '>=', $today);
            });

        return $this->patientRollupQuery($cases);
    }

    /**
     * One row per patient over a set of case rows: case count, most recent
     * activity and most recent anchor (activity, else case start).
     */
    private function patientRollupQuery(QueryBuilder $cases): QueryBuilder
    {
        return DB::query()
            ->fromSub($cases, 'case_rows')
            ->select('case_rows.patient_id')
            ->selectRaw('COUNT(*) AS lapsed_cases_count')
            ->selectRaw('MAX(case_rows.last_activity_date) AS last_activity_date')
            ->selectRaw('MAX(case_rows.anchor_date) AS anchor_date')
            ->groupBy('case_rows.patient_id');
    }

    private function limitRollup(QueryBuilder $rollup, ?int $limit): QueryBuilder
    {
        $rollup->orderBy('anchor_date')->orderBy('patient_id');

        if ($limit !== null) {
            $rollup->limit(max(1, $limit));
        }

        return $rollup;
    }

    /**
     * @return list<array{
     *     patient_id: int,
     *     full_name: string,
     *     initials: string,
     *     file_no: string|null,
     *     phone: string|null,
     *     last_session_date: string|null,
     *     days_inactive: int,
     *     open_cases_count: int,
     * }>
     */
    private function mapPatientRollup(QueryBuilder $rollup): array
    {
        $rows = $rollup->get();

        $patients = Patient::query()
            ->with('user:id,first_name,middle_name,last_name,phone')
            ->whereIn('id', $rows->pluck('patient_id')->all())
            ->get(['id', 'user_id', 'therapist_id', 'file_no'])
            ->keyBy('id');

        $today = CarbonImmutable::today();

        return $rows
            ->map(static function (object $row) use ($patients, $today): ?array {
                $patient = $patients->get((int) $row->patient_id);

                if ($patient === null) {
                    return null;
                }

                $lastActivity = filled($row->last_activity_date)
                    ? CarbonImmutable::parse((string) $row->last_activity_date)->startOfDay()
                    : null;

                return [
                    'patient_id' => (int) $patient->id,
                    'full_name' => $patient->fullName(),
                    'initials' => $patient->user?->initials() ?? '',
                    'file_no' => $patient->file_no !== null ? (string) $patient->file_no : null,
                    'phone' => $patient->phone,
                    'last_session_date' => $lastActivity?->format('M d, Y'),
                    'days_inactive' => (int) CarbonImmutable::parse((string) $row->anchor_date)
                        ->startOfDay()
                        ->diffInDays($today),
                    'open_cases_count' => (int) $row->lapsed_cases_count,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The one "lapsed" definition (dashboard and briefing follow-ups, monthly
     * neglected-cases email). Per case, not per patient — the Analysis page
     * lists patients and uses {@see unbookedPatientsQuery()} instead.
     *
     * - open case: status active or on_hold, on a live (non-trashed) patient
     *   link, owned by this therapist
     * - activity: the later of the case's last workout session by this
     *   therapist and the patient's last completed appointment with this
     *   therapist (appointments rarely carry a case link, so they count for
     *   every open case of that patient)
     * - a case with no activity yet is measured from its start date, so a
     *   newly opened case is not flagged before the window has passed
     * - lapsed: that date is more than {@see LAPSED_AFTER_DAYS} days ago
     *
     * Rows: patient_id, case_id, case_title, case_status, last_session_date,
     * last_appointment_date, case_start_date, last_activity_date, anchor_date.
     */
    private function lapsedCasesQuery(int $therapistUserId): QueryBuilder
    {
        $cutoff = Carbon::today()->subDays(self::LAPSED_AFTER_DAYS)->toDateString();

        return DB::query()
            ->fromSub($this->openCaseActivityQuery($therapistUserId), 'open_case_activity')
            ->select('open_case_activity.*')
            ->where('open_case_activity.anchor_date', '<', $cutoff);
    }

    /**
     * Every open case (active|on_hold, live patient link, this therapist) with
     * its activity dates — the base of both {@see lapsedCasesQuery()} and
     * {@see unbookedPatientsQuery()}.
     *
     * "Activity" counts any completed appointment, including one auto-closed
     * at its end time. This is deliberately looser than the confirmed-session
     * metrics: the question here is when the patient was last on the schedule,
     * not whether the therapist signed the session off.
     */
    private function openCaseActivityQuery(int $therapistUserId): QueryBuilder
    {
        // Pre-aggregate once per injury / patient, then left-join — avoids
        // correlated selectSub(MAX(...)) per open-case row on hot paths.
        $lastSessions = DB::table('workout_sessions')
            ->select('injury_id')
            ->selectRaw('MAX(session_date) AS last_session_date')
            ->where('therapist_id', $therapistUserId)
            ->groupBy('injury_id');

        $lastAppointments = DB::table('appointment_schedules')
            ->select('patient_id')
            ->selectRaw('MAX(date) AS last_appointment_date')
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Completed->value)
            ->groupBy('patient_id');

        $openCases = DB::table('patients')
            ->join('injuries', function ($join): void {
                $join->on('injuries.user_id', '=', 'patients.user_id')
                    ->on('injuries.therapist_id', '=', 'patients.therapist_id');
            })
            ->leftJoinSub($lastSessions, 'last_sessions', 'last_sessions.injury_id', '=', 'injuries.id')
            ->leftJoinSub($lastAppointments, 'last_appointments', 'last_appointments.patient_id', '=', 'patients.id')
            ->where('patients.therapist_id', $therapistUserId)
            ->whereNull('patients.deleted_at')
            ->whereIn('injuries.status', $this->openInjuryStatuses())
            ->select([
                'patients.id AS patient_id',
                'injuries.id AS case_id',
                'injuries.title AS case_title',
                'injuries.status AS case_status',
                'last_sessions.last_session_date',
                'last_appointments.last_appointment_date',
            ])
            ->selectRaw('COALESCE(injuries.injury_date, injuries.created_at::date) AS case_start_date');

        $withActivity = DB::query()
            ->fromSub($openCases, 'open_cases')
            ->select('open_cases.*')
            ->selectRaw('GREATEST(open_cases.last_session_date, open_cases.last_appointment_date) AS last_activity_date');

        return DB::query()
            ->fromSub($withActivity, 'case_activity')
            ->select('case_activity.*')
            ->selectRaw('COALESCE(case_activity.last_activity_date, case_activity.case_start_date) AS anchor_date');
    }

    /**
     * @return SupportCollection<int, object>
     */
    private function orderedLapsedCases(int $therapistUserId, int $limit): SupportCollection
    {
        return $this->lapsedCasesQuery($therapistUserId)
            ->orderBy('anchor_date')
            ->orderBy('case_id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  SupportCollection<int, object>  $rows
     * @return SupportCollection<int, PendingFollowUpData>
     */
    private function mapLapsedCases(SupportCollection $rows): SupportCollection
    {
        // Same narrow select discipline as {@see mapPatientRollup()} — only id +
        // name parts; skip encrypted Patient columns and unused User fields.
        $patients = Patient::query()
            ->with('user:id,first_name,middle_name,last_name')
            ->whereIn('id', $rows->pluck('patient_id')->unique()->all())
            ->get(['id', 'user_id'])
            ->keyBy('id');

        $today = CarbonImmutable::today();

        return $rows
            ->map(static function (object $row) use ($patients, $today): ?PendingFollowUpData {
                $patient = $patients->get((int) $row->patient_id);

                if ($patient === null) {
                    return null;
                }

                $lastActivity = filled($row->last_activity_date)
                    ? CarbonImmutable::parse((string) $row->last_activity_date)->startOfDay()
                    : null;

                return new PendingFollowUpData(
                    patientId: (int) $patient->id,
                    patientName: $patient->fullName(),
                    patientInitials: $patient->user?->initials() ?? '',
                    caseId: (int) $row->case_id,
                    caseTitle: trim((string) $row->case_title),
                    caseStatus: (string) $row->case_status,
                    lastSessionDate: $lastActivity,
                    daysSinceLastSession: $lastActivity !== null
                        ? (int) $lastActivity->diffInDays($today)
                        : null,
                );
            })
            ->filter()
            ->values();
    }

    public function countOpenCasesForTherapist(int $therapistUserId): int
    {
        return (int) Cache::remember(
            self::openCaseCountKey($therapistUserId),
            self::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => $this->constrainHasOpenCase(
                Patient::query()->where('therapist_id', $therapistUserId),
            )->count(),
        );
    }

    public function countClosedCasesForTherapist(int $therapistUserId): int
    {
        return (int) Cache::remember(
            self::closedCaseCountKey($therapistUserId),
            self::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => $this->constrainHasNoOpenCase(
                Patient::query()->where('therapist_id', $therapistUserId),
            )->count(),
        );
    }

    /**
     * Patients whose case window overlaps the inclusive [$from, $to] period.
     *
     * Overlap, not current status: a case that closed inside the period still
     * counts for that period, which is why the yearly card can exceed the
     * monthly one.
     */
    public function countPatientsWithOpenCaseDuring(
        int $therapistUserId,
        CarbonInterface $from,
        CarbonInterface $to,
    ): int {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->whereHas(
                'injuries',
                static function (Builder $injuryQuery) use ($fromDate, $toDate): void {
                    $injuryQuery
                        ->whereDate('injury_date', '<=', $toDate)
                        ->where(static function (Builder $stillOpenOrClosedAfterStart) use ($fromDate): void {
                            $stillOpenOrClosedAfterStart
                                ->whereNull('end_date')
                                ->orWhereDate('end_date', '>=', $fromDate);
                        });
                },
            )
            ->count();
    }
}
