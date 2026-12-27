<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\Actions\ListExerciseSessionUsageAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\DTO\ListExerciseSessionUsagePayloadData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Requests\ExerciseLibraryRules;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\AdminExerciseCreater;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Http\Data\Admin\Exercises\AdminExerciseCardData;
use App\Http\Data\Admin\Exercises\AdminExerciseDetailData;
use App\Http\Data\Admin\Exercises\AdminExerciseOptionsData;
use App\Http\Data\Admin\Exercises\AdminExerciseUsageData;
use App\Http\Data\Shared\Exercises\ExerciseLabels;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\PageMeta;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Admin exercise library and detail.
 */
final class AdminExerciseController
{
    public function index(Request $request, ListExerciseLibraryAction $action): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);
        $validated = $request->validate(ExerciseLibraryRules::adminList());

        $result = $action->execute(new ListExerciseLibraryData(
            panel: ExerciseApiPanel::Admin,
            query: new ExerciseLibraryQueryData(
                page: (int) ($validated['page'] ?? 1),
                perPage: ExerciseLibraryQueryData::DEFAULT_PER_PAGE,
                search: trim((string) ($validated['search'] ?? '')),
                bodyArea: trim((string) ($validated['body_area'] ?? '')),
                difficulty: trim((string) ($validated['difficulty'] ?? '')),
                activeStatus: (string) ($validated['active_status'] ?? 'all'),
                defaultFilter: (string) ($validated['default_filter'] ?? 'all'),
            ),
            includeStats: true,
        ));

        $extra = Arr::except($result, ['data', 'page']);
        if (isset($extra['filterOptions'])) {
            $extra['filterOptions'] = ExerciseLabels::labelledFilterOptions($extra['filterOptions']);
        }

        return new JsonResponse([
            'data' => array_map(AdminExerciseCardData::forRow(...), $result['data']),
            ...$extra,
            'meta' => PageMeta::of($result['page']),
        ]);
    }

    public function options(TherapistUserSelectRepository $therapists): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        return new JsonResponse(['data' => AdminExerciseOptionsData::forTherapists($therapists->allTherapistsForAdminSelectOrderedByLabel())]);
    }

    public function store(Request $request, CreateExerciseAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $this->guardRate('createExercise');

        $resolved = $this->validatedWrite($request, null);
        $exercise = $action->execute(ExercisePayloadNormalizer::toCreateData(
            $resolved['validated'],
            userId: $resolved['user_id'],
            isDefault: (bool) $resolved['validated']['is_default'],
        ));

        return MutationResultResource::created((int) $exercise->id);
    }

    public function show(string $exercise, ExerciseRepository $exercises, TherapistUserSelectRepository $therapists): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('view', $record);

        return new JsonResponse(['data' => AdminExerciseDetailData::forExercise($record, $therapists->allTherapistsForAdminSelectOrderedByLabel(), auth()->id() !== null ? (int) auth()->id() : null)]);
    }

    public function update(Request $request, string $exercise, ExerciseRepository $exercises, UpdateExerciseAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('updateExercise');

        $resolved = $this->validatedWrite($request, $record);
        $action->execute(ExercisePayloadNormalizer::toUpdateData(
            $resolved['validated'],
            id: (int) $record->id,
            userId: $resolved['user_id'],
            isDefault: (bool) $resolved['validated']['is_default'],
        ));

        return MutationResultResource::updated();
    }

    public function destroy(string $exercise, ExerciseRepository $exercises, DeleteExerciseAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('delete', $record);

        try {
            $action->execute((int) $record->id);
        } catch (ExerciseCannotBeDeleted $exception) {
            throw ValidationException::withMessages(['exercise' => $exception->getMessage()]);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return MutationResultResource::deleted();
    }

    public function usage(Request $request, string $exercise, ExerciseRepository $exercises, ListExerciseSessionUsageAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('view', $record);
        $validated = $request->validate(ExerciseLibraryRules::adminUsage());
        $therapistToken = trim((string) ($validated['therapist_id'] ?? ''));
        $search = trim((string) ($validated['search'] ?? ''));

        $result = $action->execute(new ListExerciseSessionUsagePayloadData(
            panel: ExerciseApiPanel::Admin,
            query: new ListExerciseSessionUsageData(
                exerciseId: (int) $record->id,
                page: (int) ($validated['page'] ?? 1),
                perPage: 50,
                maxPages: 100,
                search: $search !== '' ? $search : null,
                therapistId: $therapistToken !== '' ? EncryptedId::decode($therapistToken) : null,
            ),
        ));

        return new JsonResponse(['data' => AdminExerciseUsageData::forResult($result, request())]);
    }

    public function storeDocument(Request $request, string $exercise, ExerciseRepository $exercises, UploadExerciseDocumentFileAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('uploadExerciseDocument');

        $validated = $request->validate(ExerciseLibraryRules::document(), ExerciseLibraryRules::documentMessages());
        /** @var UploadedFile $file */
        $file = $validated['file'];

        $action->execute(new UploadExerciseDocumentFileData(
            exerciseId: (int) $record->id,
            uploadedBy: (int) auth()->id(),
            file: $file,
            category: ExerciseDocumentCategoryResolver::resolve((string) $file->getMimeType(), (string) $file->getClientOriginalExtension()),
            uploaderIsAdmin: true,
        ));

        return MutationResultResource::of(['uploaded' => true], 201);
    }

    public function destroyDocument(string $exercise, string $document, ExerciseRepository $exercises, ExerciseDocumentService $documents, DeleteExerciseDocumentFileAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('deleteExerciseDocument');
        $documentId = EncryptedId::decode($document);
        $row = $documents->findById($documentId);
        abort_unless($row !== null && (int) $row->exercise_id === (int) $record->id, 404);

        $action->execute(new DeleteExerciseDocumentData(
            documentId: $documentId,
            deletedBy: (int) auth()->id(),
        ));

        return MutationResultResource::deleted();
    }

    private function exercise(string $encrypted, ExerciseRepository $exercises): Exercise
    {
        $record = $exercises->findForAdminDetails(EncryptedId::decode($encrypted));
        abort_if($record === null, 404);

        return $record;
    }

    /**
     * @return array{validated: array<string, mixed>, user_id: int|null}
     */
    private function validatedWrite(Request $request, ?Exercise $current): array
    {
        $therapistToken = trim((string) $request->input('creater_therapist_id', ''));
        $request->merge(AdminExerciseCreater::payload(
            $request->all(),
            $therapistToken !== '' ? EncryptedId::decode($therapistToken) : null,
        ));

        $validated = $request->validate(ExerciseLibraryRules::adminWrite(
            $current?->only(ExerciseFormRules::CHOICE_COLUMNS) ?? [],
            forUpdate: $current !== null,
        ));

        return AdminExerciseCreater::resolve($validated, $current?->user_id !== null ? (int) $current->user_id : null);
    }

    private function guardRate(string $method): void
    {
        if (! ExerciseRateLimiter::attemptApi($method, 30, 60)) {
            abort(429, 'Too many requests. Please wait a moment and try again.');
        }
    }
}
