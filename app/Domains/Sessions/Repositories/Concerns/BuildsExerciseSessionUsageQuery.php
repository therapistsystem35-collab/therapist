<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Repositories\Concerns;

use App\Core\Support\Like;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Models\SessionExercise;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

trait BuildsExerciseSessionUsageQuery
{
    /**
     * The prescription grain: one row per exercise prescribed in a workout
     * session, joined to the session and the case it belongs to. Every caller
     * that counts or lists prescriptions starts here, so the join shape (and
     * therefore what "prescribed" means) is defined once.
     *
     * @return Builder<SessionExercise>
     */
    private function exerciseSessionUsageCoreQuery(): Builder
    {
        return SessionExercise::query()
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercise.session_id')
            ->join('injuries', 'injuries.id', '=', 'workout_sessions.injury_id');
    }

    /**
     * @return Builder<SessionExercise>
     */
    private function baseExerciseSessionUsageQuery(int $exerciseId): Builder
    {
        return $this->exerciseSessionUsageCoreQuery()
            ->select('session_exercise.*')
            ->leftJoin('users as session_therapists', 'session_therapists.id', '=', 'workout_sessions.therapist_id')
            ->leftJoin('users as session_patients', 'session_patients.id', '=', 'injuries.user_id')
            ->where('session_exercise.exercise_id', $exerciseId);
    }

    /**
     * Most-prescribed exercises for one therapist's own caseload, over
     * sessions dated in [$from, $to].
     *
     * Scoped by injuries.therapist_id (case ownership), matching the
     * injuryTherapistUserId filter in {@see applyExerciseSessionUsageFilters()};
     * a session another therapist logged on this therapist's case still counts,
     * and a session this therapist logged on someone else's case does not.
     *
     * @return list<array{exercise_id: int, times_prescribed: int, patients: int}>
     */
    private function topExerciseUsageForTherapist(
        int $therapistUserId,
        Carbon $from,
        Carbon $to,
        int $limit,
    ): array {
        return $this->exerciseSessionUsageCoreQuery()
            ->where('injuries.therapist_id', $therapistUserId)
            ->whereBetween('workout_sessions.session_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('session_exercise.exercise_id')
            ->selectRaw('session_exercise.exercise_id AS exercise_id')
            ->selectRaw('COUNT(*) AS times_prescribed')
            ->selectRaw('COUNT(DISTINCT injuries.user_id) AS patients')
            ->orderByDesc('times_prescribed')
            ->orderBy('session_exercise.exercise_id')
            ->limit($limit)
            ->get()
            ->map(static fn ($row): array => [
                'exercise_id' => (int) $row->exercise_id,
                'times_prescribed' => (int) $row->times_prescribed,
                'patients' => (int) $row->patients,
            ])
            ->all();
    }

    /**
     * @param  Builder<SessionExercise>  $query
     */
    private function applyExerciseSessionUsageFilters(Builder $query, ListExerciseSessionUsageData $data): void
    {
        if ($data->injuryTherapistUserId !== null && $data->injuryTherapistUserId > 0) {
            $query->where('injuries.therapist_id', $data->injuryTherapistUserId);
        }

        if ($data->patientUserId !== null && $data->patientUserId > 0) {
            $query->where('injuries.user_id', $data->patientUserId);
        }

        if ($data->therapistId !== null && $data->therapistId > 0) {
            $query->where('workout_sessions.therapist_id', $data->therapistId);
        }

        if ($data->injuryId !== null && $data->injuryId > 0) {
            $query->where('workout_sessions.injury_id', $data->injuryId);
        }

        if ($data->sessionId !== null && $data->sessionId > 0) {
            $query->where('session_exercise.session_id', $data->sessionId);
        }

        if ($data->sessionExerciseId !== null && $data->sessionExerciseId > 0) {
            $query->where('session_exercise.id', $data->sessionExerciseId);
        }

        $search = $data->search !== null ? trim($data->search) : '';
        if ($search !== '') {
            $like = Like::contains($search);
            $query->where(function (Builder $inner) use ($search, $like): void {
                if (ctype_digit($search)) {
                    $id = (int) $search;
                    $inner->orWhere('session_exercise.id', $id)
                        ->orWhere('session_exercise.session_id', $id)
                        ->orWhere('workout_sessions.injury_id', $id)
                        ->orWhere('injuries.user_id', $id);
                }

                $inner->orWhere('session_therapists.first_name', 'like', $like)
                    ->orWhere('session_therapists.middle_name', 'like', $like)
                    ->orWhere('session_therapists.last_name', 'like', $like)
                    ->orWhere('session_therapists.email', 'like', $like)
                    ->orWhere('session_patients.first_name', 'like', $like)
                    ->orWhere('session_patients.middle_name', 'like', $like)
                    ->orWhere('session_patients.last_name', 'like', $like)
                    ->orWhere('session_patients.email', 'like', $like)
                    ->orWhere('injuries.title', 'like', $like)
                    ->orWhere('injuries.diagnose', 'like', $like)
                    ->orWhere('session_exercise.notes', 'like', $like);
            });
        }

        $this->applyExerciseSessionUsageDateFilters($query, $data);
    }

    /**
     * @param  Builder<SessionExercise>  $query
     */
    private function applyExerciseSessionUsageDateFilters(Builder $query, ListExerciseSessionUsageData $data): void
    {
        $preset = $data->datePreset !== '' ? $data->datePreset : 'all';

        if ($preset === 'all') {
            return;
        }

        $table = 'workout_sessions';

        if ($preset === '7d') {
            $query->where($table.'.session_date', '>=', Carbon::now()->subDays(7)->toDateString());

            return;
        }

        if ($preset === '30d') {
            $query->where($table.'.session_date', '>=', Carbon::now()->subDays(30)->toDateString());

            return;
        }

        if ($preset === '90d') {
            $query->where($table.'.session_date', '>=', Carbon::now()->subDays(90)->toDateString());

            return;
        }

        if ($preset !== 'custom') {
            return;
        }

        if ($data->dateFrom !== null && $data->dateFrom !== '') {
            $query->where($table.'.session_date', '>=', $data->dateFrom);
        }

        if ($data->dateTo !== null && $data->dateTo !== '') {
            $query->where($table.'.session_date', '<=', $data->dateTo);
        }
    }

    /**
     * @return list<array{user_id: int, label: string}>
     */
    private function mapTherapistFilterOptionsFromRows(Collection $rows): array
    {
        return $rows
            ->map(static function (object $row): array {
                $first = trim((string) ($row->first_name ?? ''));
                $middle = trim((string) ($row->middle_name ?? ''));
                $last = trim((string) ($row->last_name ?? ''));
                $parts = array_values(array_filter([$first, $middle, $last], static fn (string $p): bool => $p !== ''));
                $label = $parts !== [] ? implode(' ', $parts) : (string) ($row->email ?? 'User #'.(int) $row->user_id);

                return [
                    'user_id' => (int) $row->user_id,
                    'label' => $label,
                ];
            })
            ->values()
            ->all();
    }
}
