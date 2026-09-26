<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\Concerns\ConstrainsPatientOpenCases;
use App\Domains\Sessions\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PatientCaseMetricsRepository
{
    use ConstrainsPatientOpenCases;

    public const PENDING_FOLLOW_UP_DAYS = 30;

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
     * Return the oldest overdue open cases for one therapist.
     *
     * Qualification stays in PostgreSQL: a case is pending when it is active/on-hold
     * and has no therapist-owned workout session on or after the 30-day cutoff. The
     * NOT EXISTS predicate deliberately includes cases that have never had a session.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findPendingFollowUpsForTherapist(
        int $therapistUserId,
        int $limit = 6,
    ): SupportCollection {
        return $this->mapPendingFollowUps(
            $this->pendingFollowUpsQuery($therapistUserId)
                ->limit(max(1, $limit))
                ->get(),
        );
    }

    /**
     * Unbounded pending follow-ups for the monthly neglected-cases mail job only.
     *
     * Do not call from Filament / Livewire / HTTP controllers — use
     * {@see findPendingFollowUpsForTherapist()} with an explicit limit for UI.
     * Soft-capped so a pathological therapist caseload cannot blow mail/Excel memory.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findAllPendingFollowUpsForTherapist(int $therapistUserId): SupportCollection
    {
        return $this->mapPendingFollowUps(
            $this->pendingFollowUpsQuery($therapistUserId)
                ->limit(self::BATCH_PENDING_FOLLOW_UPS_MAX)
                ->get(),
        );
    }

    private function pendingFollowUpsQuery(int $therapistUserId): Builder
    {
        $cutoff = Carbon::today()
            ->subDays(self::PENDING_FOLLOW_UP_DAYS)
            ->toDateString();

        return Patient::query()
            ->select('patients.*')
            ->selectRaw('injuries.id AS pending_follow_up_case_id')
            ->selectRaw('injuries.title AS pending_follow_up_case_title')
            ->selectRaw('injuries.status AS pending_follow_up_case_status')
            ->selectSub(
                WorkoutSession::query()
                    ->selectRaw('MAX(workout_sessions.session_date)')
                    ->whereColumn('workout_sessions.injury_id', 'injuries.id')
                    ->where('workout_sessions.therapist_id', $therapistUserId),
                'pending_follow_up_last_session_date',
            )
            ->join('injuries', function ($join): void {
                $join->on('injuries.user_id', '=', 'patients.user_id')
                    ->on('injuries.therapist_id', '=', 'patients.therapist_id');
            })
            ->with('user')
            ->where('patients.therapist_id', $therapistUserId)
            ->whereIn('injuries.status', $this->openInjuryStatuses())
            ->whereNotExists(function ($query) use ($therapistUserId, $cutoff): void {
                $query->selectRaw('1')
                    ->from('workout_sessions as recent_sessions')
                    ->whereColumn('recent_sessions.injury_id', 'injuries.id')
                    ->where('recent_sessions.therapist_id', $therapistUserId)
                    ->where('recent_sessions.session_date', '>=', $cutoff);
            })
            ->orderByRaw('pending_follow_up_last_session_date ASC NULLS FIRST')
            ->orderBy('injuries.id');
    }

    /**
     * @param  Collection<int, Patient>  $patients
     * @return SupportCollection<int, PendingFollowUpData>
     */
    private function mapPendingFollowUps(Collection $patients): SupportCollection
    {
        return $patients->toBase()
            ->map(static function (Patient $patient): PendingFollowUpData {
                $lastSessionDate = filled($patient->pending_follow_up_last_session_date)
                    ? CarbonImmutable::parse((string) $patient->pending_follow_up_last_session_date)->startOfDay()
                    : null;

                return new PendingFollowUpData(
                    patientId: (int) $patient->id,
                    patientName: $patient?->fullName() ?? '',
                    patientInitials: $patient?->user?->initials() ?? '',
                    caseId: (int) $patient->pending_follow_up_case_id,
                    caseTitle: trim((string) $patient->pending_follow_up_case_title),
                    caseStatus: (string) $patient->pending_follow_up_case_status,
                    lastSessionDate: $lastSessionDate,
                    daysSinceLastSession: $lastSessionDate !== null
                        ? (int) $lastSessionDate->diffInDays(CarbonImmutable::today())
                        : null,
                );
            });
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
