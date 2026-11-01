<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\BackfillExerciseLibraryImagesAction;
use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\ImportExerciseLibraryAction;
use App\Domains\Exercises\Actions\WipeExercisesAction;
use App\Domains\Exercises\DTO\BackfillExerciseLibraryImagesData;
use App\Domains\Exercises\DTO\ImportExerciseLibraryData;
use App\Domains\Exercises\DTO\WipeExercisesData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseLibraryBatchGuard;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Admin exercise library import, cover backfill, and wipe (Filament ExerciseLibraryImport).
 */
final class AdminExerciseLibraryImportController
{
    public function show(Request $request, ExerciseRepository $exercises): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $search = trim((string) $request->query('q', ''));

        return response()->json([
            'data' => [
                'progress' => $this->progress(),
                'body_areas' => ExerciseBodyAreas::values(),
                'target_muscles' => ExerciseTargetMuscles::values(),
                'exercises' => array_map(static function (array $row): array {
                    return [
                        'id' => EncryptedId::encode((int) $row['id']),
                        'name' => $row['name'],
                    ];
                }, $exercises->searchForAdminWipePicker($search, 40)),
            ],
        ]);
    }

    public function import(Request $request, ImportExerciseLibraryAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $validated = $request->validate([
            'from_source_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'to_source_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'gte:from_source_id'],
        ], [], [
            'from_source_id' => 'from exercise id',
            'to_source_id' => 'to exercise id',
        ]);
        $this->guardOps();

        try {
            $result = $action->execute(new ImportExerciseLibraryData(
                adminUserId: (int) auth()->id(),
                fromSourceId: isset($validated['from_source_id']) ? (int) $validated['from_source_id'] : null,
                toSourceId: isset($validated['to_source_id']) ? (int) $validated['to_source_id'] : null,
            ));
        } catch (ExerciseLibraryBatchAlreadyRunning $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['from_source_id' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not queue the exercise library import. Please try again.'], 500);
        }

        return response()->json(['data' => $this->queued('import', $result['queued_source_ids'], $result['queued_jobs'])], 202);
    }

    public function backfill(BackfillExerciseLibraryImagesAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $this->guardOps();

        try {
            $result = $action->execute(new BackfillExerciseLibraryImagesData(adminUserId: (int) auth()->id()));
        } catch (ExerciseLibraryBatchAlreadyRunning $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not queue the missing cover backfill. Please try again.'], 500);
        }

        return response()->json(['data' => $this->queued('backfill', $result['queued_exercise_ids'], $result['queued_jobs'])], 202);
    }

    public function wipePreview(Request $request, ExerciseRepository $exercises): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $filters = $this->wipeFilters($request);

        return response()->json([
            'data' => [
                'count' => count($exercises->idsForAdminWipe(
                    wipeAll: $request->boolean('wipe_all'),
                    activeStatus: $filters['active'],
                    bodyArea: $filters['body'],
                    targetMuscle: $filters['muscle'],
                )),
            ],
        ]);
    }

    public function wipe(Request $request, WipeExercisesAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $filters = $this->wipeFilters($request);
        $this->guardOps();

        try {
            $result = $action->execute(new WipeExercisesData(
                adminUserId: (int) auth()->id(),
                wipeAll: $request->boolean('wipe_all'),
                activeStatus: $filters['active'],
                bodyArea: $filters['body'],
                targetMuscle: $filters['muscle'],
            ));
        } catch (ExerciseLibraryBatchAlreadyRunning $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not queue the exercise wipe. Please try again.'], 500);
        }

        return response()->json(['data' => $this->queued('wipe', $result['queued_exercise_ids'], $result['queued_jobs'])], 202);
    }

    public function destroy(Request $request, ExerciseRepository $exercises, DeleteExerciseAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $validated = $request->validate(['exercise_id' => ['required', 'string']]);
        $exercise = $exercises->findById(EncryptedId::decode($validated['exercise_id']));
        abort_if($exercise === null, 404);
        Gate::authorize('delete', $exercise);

        if (! ExerciseRateLimiter::attemptLivewire('deleteExerciseByName', 30, 60)) {
            abort(429, 'Too many delete requests. Please wait a moment and try again.');
        }

        try {
            $action->execute((int) $exercise->id);
        } catch (ExerciseCannotBeDeleted $exception) {
            throw ValidationException::withMessages(['exercise_id' => $exception->getMessage()]);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return response()->json(['data' => ['deleted' => true, 'name' => $exercise->name]]);
    }

    /**
     * @return array{active: bool, percent: int, processed: int, total: int, label: string, kind: string}
     */
    private function progress(): array
    {
        $row = ExerciseLibraryBatchGuard::latestUnfinishedBatchForAdmin((int) auth()->id());
        if ($row === null) {
            return ['active' => false, 'percent' => 0, 'processed' => 0, 'total' => 0, 'label' => '', 'kind' => ''];
        }

        $total = max(0, (int) $row->total_jobs);
        $processed = max(0, $total - max(0, (int) $row->pending_jobs));
        $kind = str_contains((string) $row->name, 'images-backfill')
            ? 'backfill'
            : (str_contains((string) $row->name, 'wipe') ? 'wipe' : 'import');

        return [
            'active' => true,
            'percent' => $total > 0 ? (int) min(100, round(($processed / $total) * 100)) : 0,
            'processed' => $processed,
            'total' => $total,
            'label' => match ($kind) {
                'backfill' => 'Attaching missing covers',
                'wipe' => 'Deleting exercises',
                default => 'Importing exercise library',
            },
            'kind' => $kind,
        ];
    }

    /**
     * @return array{active: 'active'|'inactive'|null, body: string|null, muscle: string|null}
     */
    private function wipeFilters(Request $request): array
    {
        $validated = $request->validate([
            'active_status' => ['sometimes', 'nullable', 'string', 'in:active,inactive'],
            'body_area' => ['sometimes', 'nullable', 'string', 'max:120'],
            'target_muscle' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $active = trim((string) ($validated['active_status'] ?? ''));
        $body = trim((string) ($validated['body_area'] ?? ''));
        $muscle = trim((string) ($validated['target_muscle'] ?? ''));

        return [
            'active' => in_array($active, ['active', 'inactive'], true) ? $active : null,
            'body' => $body !== '' ? $body : null,
            'muscle' => $muscle !== '' ? $muscle : null,
        ];
    }

    /**
     * @return array{kind: string, queued: int, jobs: int, message: string}
     */
    private function queued(string $kind, int $count, int $jobs): array
    {
        $message = match ($kind) {
            'backfill' => $count === 0
                ? 'No imported exercises are missing cover images.'
                : "Queued cover attach for {$count} exercise(s) across {$jobs} job(s).",
            'wipe' => $count === 0
                ? 'No matching exercises available to delete (session-linked rows are kept).'
                : "Queued delete for {$count} exercise(s) across {$jobs} job(s).",
            default => $count === 0
                ? 'No matching rows found for that selection.'
                : "Queued {$count} exercises across {$jobs} job(s). Already imported rows will be skipped.",
        };

        return ['kind' => $kind, 'queued' => $count, 'jobs' => $jobs, 'message' => $message];
    }

    private function guardOps(): void
    {
        if (! ExerciseRateLimiter::attemptLibraryImportOps()) {
            abort(429, 'Library import, backfill, and wipe can only be queued once per minute.');
        }
    }
}
