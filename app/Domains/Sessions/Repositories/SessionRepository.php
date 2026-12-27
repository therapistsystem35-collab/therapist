<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Repositories;

use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection;

class SessionRepository
{
    /**
     * Soft cap for physio case-detail carousel + pain chart (newest first).
     * Ordinals remain global via window over the full case.
     */
    public const int CASE_LIST_MAX = 150;

    /**
     * Columns for case-detail list chrome. Omits encrypted bulk text
     * (`notes`, `feedback`, `treatment`) so list hydrate does not decrypt them.
     * Keeps `progression_evaluation` for the pain chart tooltip.
     *
     * @var list<string>
     */
    public const array CASE_LIST_COLUMNS = [
        'id',
        'injury_id',
        'therapist_id',
        'session_date',
        'duration_minutes',
        'pain_level_before',
        'pain_level_after',
        'progression_evaluation',
        'created_at',
        'updated_at',
    ];

    /**
     * @return Collection<int, WorkoutSession>
     */
    public function listForCase(int $injuryId): Collection
    {
        $sessions = WorkoutSession::query()
            ->select(self::CASE_LIST_COLUMNS)
            ->selectRaw(
                'ROW_NUMBER() OVER (ORDER BY session_date ASC NULLS LAST, id ASC) AS case_ordinal',
            )
            ->where('injury_id', $injuryId)
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->limit(self::CASE_LIST_MAX)
            ->get();

        $sessions->each(static function (WorkoutSession $session): void {
            $session->setAttribute('case_ordinal', (int) $session->getAttribute('case_ordinal'));
        });

        return $sessions;
    }

    /**
     * 1-based position of a session within its whole case, oldest first (same order as `listForCase`'s
     * `case_ordinal`: date ascending with undated last, then id).
     */
    public function caseOrdinal(WorkoutSession $session): int
    {
        $date = $session->session_date?->format('Y-m-d');

        $before = WorkoutSession::query()
            ->where('injury_id', $session->injury_id)
            ->where('id', '!=', $session->id)
            ->where(static function ($query) use ($date, $session): void {
                if ($date === null) {
                    $query->whereNotNull('session_date')
                        ->orWhere(static fn ($same) => $same->whereNull('session_date')->where('id', '<', $session->id));

                    return;
                }

                $query->whereNotNull('session_date')
                    ->where(static function ($inner) use ($date, $session): void {
                        $inner->whereDate('session_date', '<', $date)
                            ->orWhere(static function ($same) use ($date, $session): void {
                                $same->whereDate('session_date', $date)->where('id', '<', $session->id);
                            });
                    });
            })
            ->count();

        return $before + 1;
    }

    /**
     * Full session rows for a case (encrypted notes included). Documents are never loaded.
     */
    public function listFullDetailsForCase(int $injuryId, ?int $limit = null): Collection
    {
        $query = WorkoutSession::query()
            ->with(['sessionExercises.exercise'])
            ->where('injury_id', $injuryId);

        if ($limit !== null) {
            $latestIds = WorkoutSession::query()
                ->where('injury_id', $injuryId)
                ->orderByDesc('session_date')
                ->orderByDesc('id')
                ->limit($limit)
                ->pluck('id');

            if ($latestIds->isEmpty()) {
                return new Collection;
            }

            $query->whereIn('id', $latestIds);
        }

        return $query
            ->orderBy('session_date')
            ->orderBy('id')
            ->get();
    }

    public function findById(int $id): ?WorkoutSession
    {
        return WorkoutSession::query()->find($id);
    }

    public function findDaySessionsForPatient(
        int $therapistId,
        int $patientUserId,
        string $date,
    ): Collection {
        return WorkoutSession::query()
            ->where('therapist_id', $therapistId)
            ->whereDate('session_date', $date)
            ->whereHas('injury', fn ($q) => $q->where('user_id', $patientUserId))
            ->with('injury:id,title')
            ->orderBy('id')
            ->get(['id', 'injury_id', 'session_date']);
    }

    public function findLastSessionForTherapistPatient(int $therapistId, int $patientUserId): ?WorkoutSession
    {
        return WorkoutSession::query()
            ->where('therapist_id', $therapistId)
            ->whereHas('injury', fn ($q) => $q->where('user_id', $patientUserId))
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->first(['id', 'injury_id', 'session_date']);
    }

    public function sessionBelongsToCase(int $sessionId, int $injuryId): bool
    {
        if ($sessionId <= 0 || $injuryId <= 0) {
            return false;
        }

        return WorkoutSession::query()
            ->whereKey($sessionId)
            ->where('injury_id', $injuryId)
            ->exists();
    }

    public function createForCase(array $attributes): WorkoutSession
    {
        return WorkoutSession::create($attributes);
    }

    public function updateSession(
        WorkoutSession $session,
        array $attributes
    ): WorkoutSession {
        $session->update($attributes);

        return $session->fresh();
    }

    public function deleteSession(WorkoutSession $session): void
    {
        $session->delete();
    }
}
