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
use App\Domains\Exercises\Presenters\ExerciseLibraryBatchPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseLibraryImportRules;
use App\Domains\Exercises\Support\ExerciseLibraryBatchGuard;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Http\Data\Admin\Exercises\ExerciseLibraryImportData;
use App\Http\Data\Admin\Exercises\ExerciseWipePreviewData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Admin exercise library import, cover backfill, and wipe.
 * A batch already running is a 409; a job that could not be queued is a 500 with a readable `message`.
 */
final class AdminExerciseLibraryImportController
{
    public function show(Request $request, ExerciseRepository $exercises): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $search = trim((string) $request->query('q', ''));

        return new JsonResponse(['data' => ExerciseLibraryImportData::forBatch(
            ExerciseLibraryBatchGuard::latestUnfinishedBatchForAdmin((int) auth()->id()),
            $exercises->searchForAdminWipePicker($search, 40),
        )]);
    }

    public function import(Request $request, ImportExerciseLibraryAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $validated = $request->validate(ExerciseLibraryImportRules::range(), [], ExerciseLibraryImportRules::rangeAttributes());
        $this->guardOps();

        try {
            $result = $action->execute(new ImportExerciseLibraryData(
                adminUserId: (int) auth()->id(),
                fromSourceId: isset($validated['from_source_id']) ? (int) $validated['from_source_id'] : null,
                toSourceId: isset($validated['to_source_id']) ? (int) $validated['to_source_id'] : null,
            ));
        } catch (ExerciseLibraryBatchAlreadyRunning $exception) {
            abort(409, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['from_source_id' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);
            abort(500, 'Could not queue the exercise library import. Please try again.');
        }

        return MutationResultResource::of(ExerciseLibraryBatchPresenter::queued('import', $result['queued_source_ids'], $result['queued_jobs']), 202);
    }

    public function backfill(BackfillExerciseLibraryImagesAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $this->guardOps();

        try {
            $result = $action->execute(new BackfillExerciseLibraryImagesData(adminUserId: (int) auth()->id()));
        } catch (ExerciseLibraryBatchAlreadyRunning $exception) {
            abort(409, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            abort(500, 'Could not queue the missing cover backfill. Please try again.');
        }

        return MutationResultResource::of(ExerciseLibraryBatchPresenter::queued('backfill', $result['queued_exercise_ids'], $result['queued_jobs']), 202);
    }

    public function wipePreview(Request $request, ExerciseRepository $exercises): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $filters = $this->wipeFilters($request);

        return new JsonResponse(['data' => new ExerciseWipePreviewData((int) count($exercises->idsForAdminWipe(
            wipeAll: $request->boolean('wipe_all'),
            activeStatus: $filters['active'],
            bodyArea: $filters['body'],
            targetMuscle: $filters['muscle'],
        )))]);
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
            abort(409, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            abort(500, 'Could not queue the exercise wipe. Please try again.');
        }

        return MutationResultResource::of(ExerciseLibraryBatchPresenter::queued('wipe', $result['queued_exercise_ids'], $result['queued_jobs']), 202);
    }

    public function destroy(Request $request, ExerciseRepository $exercises, DeleteExerciseAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $validated = $request->validate(ExerciseLibraryImportRules::destroy());
        $exercise = $exercises->findById(EncryptedId::decode($validated['exercise_id']));
        abort_if($exercise === null, 404);
        Gate::authorize('delete', $exercise);

        if (! ExerciseRateLimiter::attemptApi('deleteExerciseByName', 30, 60)) {
            abort(429, 'Too many delete requests. Please wait a moment and try again.');
        }

        try {
            $action->execute((int) $exercise->id);
        } catch (ExerciseCannotBeDeleted $exception) {
            throw ValidationException::withMessages(['exercise_id' => $exception->getMessage()]);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return MutationResultResource::of(['deleted' => true, 'name' => (string) $exercise->name]);
    }

    /**
     * @return array{active: 'active'|'inactive'|null, body: string|null, muscle: string|null}
     */
    private function wipeFilters(Request $request): array
    {
        $validated = $request->validate(ExerciseLibraryImportRules::wipeFilters());
        $active = trim((string) ($validated['active_status'] ?? ''));
        $body = trim((string) ($validated['body_area'] ?? ''));
        $muscle = trim((string) ($validated['target_muscle'] ?? ''));

        return [
            'active' => in_array($active, ['active', 'inactive'], true) ? $active : null,
            'body' => $body !== '' ? $body : null,
            'muscle' => $muscle !== '' ? $muscle : null,
        ];
    }

    private function guardOps(): void
    {
        if (! ExerciseRateLimiter::attemptLibraryImportOps()) {
            abort(429, 'Library import, backfill, and wipe can only be queued once per minute.');
        }
    }
}
