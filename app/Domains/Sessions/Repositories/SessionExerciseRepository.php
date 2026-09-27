<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Repositories;

use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Repositories\Concerns\BuildsExerciseSessionUsageQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SessionExerciseRepository implements ISessionExerciseRepository
{
    use BuildsExerciseSessionUsageQuery;

    public function listForSession(int $sessionId): Collection
    {
        return SessionExercise::query()
            ->where('session_id', $sessionId)
            ->with('exercise')
            ->orderBy('id')
            ->get();
    }

    public function add(array $attributes): SessionExercise
    {
        return SessionExercise::create($attributes);
    }

    public function update(SessionExercise $sessionExercise, array $attributes): SessionExercise
    {
        $sessionExercise->update($attributes);

        return $sessionExercise->fresh();
    }

    public function remove(SessionExercise $sessionExercise): void
    {
        $sessionExercise->delete();
    }

    public function findById(int $id): ?SessionExercise
    {
        return SessionExercise::query()->find($id);
    }

    public function paginateForExerciseWithSessionContext(ListExerciseSessionUsageData $data): LengthAwarePaginator
    {
        $perPage = max(1, min($data->perPage, 50));
        $maxPages = max(1, min($data->maxPages, 100));
        $cap = $perPage * $maxPages;

        $query = $this->baseExerciseSessionUsageQuery($data->exerciseId);
        $this->applyExerciseSessionUsageFilters($query, $data);
        $query->orderByDesc('workout_sessions.session_date')
            ->orderByDesc('session_exercise.id');

        $fullCount = (int) (clone $query)->count('session_exercise.id');
        $total = min($fullCount, $cap);

        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($data->page, $lastPage));

        /** @var Collection<int, SessionExercise> $items */
        $items = (clone $query)
            ->with([
                'session' => static function ($relationQuery): void {
                    $relationQuery->select([
                        'id',
                        'injury_id',
                        'therapist_id',
                        'session_date',
                    ]);
                },
                'session.injury:id,user_id,therapist_id,title,diagnose,body_area',
                'session.injury.user:id,first_name,middle_name,last_name,email',
                'session.therapist:id,first_name,middle_name,last_name,email',
            ])
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'session_usage_page',
            ],
        );
    }

    public function statsForExerciseWithSessionContext(ListExerciseSessionUsageData $data): array
    {
        $perPage = max(1, min($data->perPage, 50));
        $maxPages = max(1, min($data->maxPages, 100));
        $cap = $perPage * $maxPages;

        $query = $this->baseExerciseSessionUsageQuery($data->exerciseId);
        $this->applyExerciseSessionUsageFilters($query, $data);

        $fullCount = (int) (clone $query)->count('session_exercise.id');
        $total = min($fullCount, $cap);

        $uniquePatients = (int) (clone $query)->distinct()->count('injuries.user_id');
        $uniqueSessions = (int) (clone $query)->distinct()->count('session_exercise.session_id');

        $earliest = (clone $query)->min('workout_sessions.session_date');
        $latest = (clone $query)->max('workout_sessions.session_date');

        return [
            'total' => $total,
            'full_total' => $fullCount,
            'unique_patients' => $uniquePatients,
            'unique_sessions' => $uniqueSessions,
            'earliest_date' => $earliest !== null ? (string) $earliest : null,
            'latest_date' => $latest !== null ? (string) $latest : null,
            'capped' => $fullCount > $cap,
        ];
    }

    public function therapistFilterOptionsForExercise(int $exerciseId): array
    {
        $rows = DB::table('session_exercise')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercise.session_id')
            ->join('users', 'users.id', '=', 'workout_sessions.therapist_id')
            ->where('session_exercise.exercise_id', $exerciseId)
            ->select([
                'users.id as user_id',
                'users.first_name',
                'users.middle_name',
                'users.last_name',
                'users.email',
            ])
            ->distinct()
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->get();

        return $this->mapTherapistFilterOptionsFromRows($rows);
    }

    public function patientFilterOptionsForPhysioExercise(int $exerciseId, int $therapistUserId): array
    {
        $rows = DB::table('session_exercise')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercise.session_id')
            ->join('injuries', 'injuries.id', '=', 'workout_sessions.injury_id')
            ->join('users', 'users.id', '=', 'injuries.user_id')
            ->where('session_exercise.exercise_id', $exerciseId)
            ->where('injuries.therapist_id', $therapistUserId)
            ->select([
                'users.id as user_id',
                'users.first_name',
                'users.middle_name',
                'users.last_name',
                'users.email',
            ])
            ->distinct()
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->get();

        return $rows
            ->map(static function (object $row): array {
                $first = trim((string) ($row->first_name ?? ''));
                $middle = trim((string) ($row->middle_name ?? ''));
                $last = trim((string) ($row->last_name ?? ''));
                $parts = array_values(array_filter([$first, $middle, $last], static fn (string $p): bool => $p !== ''));
                $label = $parts !== [] ? implode(' ', $parts) : (string) ($row->email ?? 'Patient #'.(int) $row->user_id);

                return [
                    'user_id' => (int) $row->user_id,
                    'label' => $label,
                ];
            })
            ->values()
            ->all();
    }

    public function injuryFilterOptionsForPhysioExercise(int $exerciseId, int $therapistUserId): array
    {
        $rows = DB::table('session_exercise')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercise.session_id')
            ->join('injuries', 'injuries.id', '=', 'workout_sessions.injury_id')
            ->where('session_exercise.exercise_id', $exerciseId)
            ->where('injuries.therapist_id', $therapistUserId)
            ->select([
                'injuries.id as injury_id',
                'injuries.title',
                'injuries.diagnose',
            ])
            ->distinct()
            ->orderBy('injuries.title')
            ->orderBy('injuries.id')
            ->get();

        return $rows
            ->map(static function (object $row): array {
                $title = trim((string) ($row->title ?? ''));
                if ($title === '') {
                    $title = trim((string) ($row->diagnose ?? ''));
                }
                $label = $title !== '' ? $title : 'Untitled case';

                return [
                    'injury_id' => (int) $row->injury_id,
                    'label' => $label,
                ];
            })
            ->values()
            ->all();
    }

    public function listForPhysioTherapistExerciseUsage(int $exerciseId, int $therapistUserId): Collection
    {
        return SessionExercise::query()
            ->select('session_exercise.*')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercise.session_id')
            ->join('injuries', 'injuries.id', '=', 'workout_sessions.injury_id')
            ->where('session_exercise.exercise_id', $exerciseId)
            ->where('injuries.therapist_id', $therapistUserId)
            ->with([
                'session' => static function ($relationQuery): void {
                    $relationQuery->select([
                        'id',
                        'injury_id',
                        'therapist_id',
                        'session_date',
                    ]);
                },
                'session.injury:id,user_id,therapist_id,title,diagnose',
                'session.injury.user:id,first_name,middle_name,last_name,email',
            ])
            ->orderByDesc('workout_sessions.session_date')
            ->orderByDesc('session_exercise.id')
            ->get();
    }
}
