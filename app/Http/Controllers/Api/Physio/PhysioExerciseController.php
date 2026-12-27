<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\Actions\ListExerciseSessionUsageAction;
use App\Domains\Exercises\Actions\PinExerciseAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityForFilterAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityForManyAction;
use App\Domains\Exercises\Actions\UnpinExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\DTO\ListExerciseSessionUsagePayloadData;
use App\Domains\Exercises\DTO\PinExerciseData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForFilterData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForManyData;
use App\Domains\Exercises\DTO\UnpinExerciseData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Exceptions\ExercisePinLimitExceededException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Requests\ExerciseLibraryRules;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\ExerciseApiRequest;
use App\Domains\Exercises\Support\ExerciseAttachmentUploads;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Exercises\Support\ExercisePinOrder;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Exercises\ExerciseCatalogData;
use App\Http\Data\Physio\Exercises\PhysioExerciseCardData;
use App\Http\Data\Physio\Exercises\PhysioExerciseDetailData;
use App\Http\Data\Physio\Exercises\PhysioExerciseUsageData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\PageMeta;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Physio exercise library and exercise details.
 * A refused pin is a 422 on `pin`, a refused visibility change or delete a 422 on `exercise`.
 */
final class PhysioExerciseController
{
    public function index(Request $request, ListExerciseLibraryAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('viewAny', Exercise::class);

        $query = ExerciseLibraryQueryData::fromPhysioInput(
            $request->query(),
            page: (int) $request->query('page', 1),
            perPage: (int) $request->query('per_page', ExerciseLibraryQueryData::DEFAULT_PER_PAGE),
        );
        $includeStats = $request->boolean('with_stats')
            || ($query->page === 1 && ! $query->hasListFilters(ExerciseLibraryQueryData::PHYSIO_DEFAULT_ACTIVE_STATUS));

        $result = $action->execute(new ListExerciseLibraryData(
            panel: ExerciseApiPanel::Physio,
            query: $query,
            therapistUserId: (int) $user->id,
            includeStats: $includeStats,
        ));

        return new JsonResponse([
            'data' => array_map(PhysioExerciseCardData::forRow(...), $result['data']),
            ...Arr::except($result, ['data', 'page']),
            'meta' => PageMeta::of($result['page']),
            'pinned_count' => ExercisePinOrder::countForTherapist((int) $user->id),
            'catalog' => ExerciseCatalogData::build(),
        ]);
    }

    /** Attachments that fail after the exercise is saved come back as `warning`. */
    public function store(Request $request, CreateExerciseAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('create', Exercise::class);
        $this->guardRate('createExercise', 30);

        $validated = $this->validatedWrite($request, ExerciseLibraryRules::physioCreate());
        $exercise = $action->execute(ExercisePayloadNormalizer::toCreateData(
            $validated,
            userId: (int) $user->id,
            isDefault: false,
        ));
        $warning = ExerciseAttachmentUploads::storeForTherapist((int) $exercise->id, $user, $request->file('documents', []));

        return MutationResultResource::of([
            'id' => EncryptedId::encode((int) $exercise->id),
            'name' => (string) $exercise->name,
            'warning' => $warning,
        ], 201);
    }

    public function show(string $exercise, ExerciseRepository $exercises): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $record = $this->visibleExercise($exercise, $exercises, $user);

        return new JsonResponse(['data' => PhysioExerciseDetailData::forExercise($record, (int) $user->id)]);
    }

    public function update(Request $request, string $exercise, ExerciseRepository $exercises, UpdateExerciseAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('updateExercise', 30);

        $validated = $this->validatedWrite($request, ExerciseLibraryRules::physioUpdate($record->only(ExerciseFormRules::CHOICE_COLUMNS)));
        $updated = $action->execute(ExercisePayloadNormalizer::toUpdateData(
            $validated,
            id: (int) $record->id,
            userId: (int) $user->id,
            isDefault: false,
        ));

        return MutationResultResource::of(['name' => (string) $updated->name]);
    }

    public function destroy(string $exercise, ExerciseRepository $exercises, DeleteExerciseAction $action): JsonResponse
    {
        PhysioRecords::therapist();
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('delete', $record);

        try {
            $action->execute((int) $record->id);
        } catch (ExerciseCannotBeDeleted $exception) {
            throw ValidationException::withMessages(['exercise' => $exception->getMessage()]);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return MutationResultResource::of(['deleted' => true, 'name' => (string) $record->name]);
    }

    public function pin(string $exercise, ExerciseRepository $exercises, PinExerciseAction $pin, UnpinExerciseAction $unpin): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $this->guardRate('togglePin', 30);
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $wasPinned = ExercisePinOrder::isPinned((int) $user->id, (int) $record->id);

        try {
            if ($wasPinned) {
                $unpin->execute(new UnpinExerciseData(exerciseId: (int) $record->id, therapistUserId: (int) $user->id));
            } else {
                $pin->execute(new PinExerciseData(exerciseId: (int) $record->id, therapistUserId: (int) $user->id));
            }
        } catch (ExercisePinLimitExceededException $exception) {
            throw ValidationException::withMessages(['pin' => $exception->getMessage()]);
        }

        return MutationResultResource::of([
            'is_pinned' => ! $wasPinned,
            'pinned_count' => ExercisePinOrder::countForTherapist((int) $user->id),
        ]);
    }

    public function active(Request $request, string $exercise, SetExerciseVisibilityAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $this->guardRate('setExerciseActive', 60);
        $validated = $request->validate(ExerciseLibraryRules::visibility());

        return $this->visibility(fn (): ExerciseVisibilityChangeData => $action->execute(
            new SetExerciseVisibilityData((int) $user->id, EncryptedId::decode($exercise), (bool) $validated['is_active']),
        ));
    }

    public function activeMany(Request $request, SetExerciseVisibilityForManyAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $this->guardRate('setSelectedExercisesActive', 20);
        $validated = $request->validate(ExerciseLibraryRules::visibilityMany());
        $ids = array_map(static fn (string $id): int => EncryptedId::decode($id), $validated['ids']);

        return $this->visibility(fn (): ExerciseVisibilityChangeData => $action->execute(
            new SetExerciseVisibilityForManyData((int) $user->id, $ids, (bool) $validated['is_active']),
        ));
    }

    public function previewActive(Request $request, SetExerciseVisibilityForFilterAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $this->guardRate('previewFilteredExercisesActive', 60);
        $validated = $request->validate(ExerciseLibraryRules::visibility());

        return MutationResultResource::of($action->preview(
            (int) $user->id,
            ExerciseLibraryQueryData::fromPhysioInput($request->all()),
            (bool) $validated['is_active'],
        )->toArray());
    }

    public function activeForFilter(Request $request, SetExerciseVisibilityForFilterAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $this->guardRate('setFilteredExercisesActive', 10);
        $validated = $request->validate(ExerciseLibraryRules::visibility());

        return $this->visibility(fn (): ExerciseVisibilityChangeData => $action->execute(
            new SetExerciseVisibilityForFilterData(
                (int) $user->id,
                ExerciseLibraryQueryData::fromPhysioInput($request->all()),
                (bool) $validated['is_active'],
            ),
        ));
    }

    /** A refused file (quota, upload rate, bad file) is a 422 on `file`. */
    public function storeDocument(Request $request, string $exercise, ExerciseRepository $exercises, UploadExerciseDocumentFileAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('uploadExerciseDocument', 30);
        $validated = $request->validate(ExerciseLibraryRules::document(), ExerciseLibraryRules::documentMessages());
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);
        /** @var UploadedFile $file */
        $file = $validated['file'];

        try {
            $action->execute(new UploadExerciseDocumentFileData(
                exerciseId: (int) $record->id,
                uploadedBy: (int) $user->id,
                file: $file,
                category: ExerciseDocumentCategoryResolver::resolve((string) $file->getMimeType(), (string) $file->getClientOriginalExtension()),
                uploaderIsAdmin: false,
                therapistProfileId: (int) $profile->id,
            ));
        } catch (StorageQuotaExceededException|UploadRateLimitException|InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['uploaded' => true], 201);
    }

    public function destroyDocument(string $exercise, string $document, ExerciseRepository $exercises, ExerciseDocumentService $documents, DeleteExerciseDocumentFileAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('deleteExerciseDocument', 30);
        $documentId = EncryptedId::decode($document);
        $row = $documents->findById($documentId);
        abort_unless($row !== null && (int) $row->exercise_id === (int) $record->id, 404);
        $action->execute(new DeleteExerciseDocumentData(documentId: $documentId, deletedBy: (int) $user->id));

        return MutationResultResource::deleted();
    }

    public function usage(Request $request, string $exercise, ExerciseRepository $exercises, ListExerciseSessionUsageAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $record = $this->visibleExercise($exercise, $exercises, $user);
        $validated = $request->validate(ExerciseLibraryRules::physioUsage());
        $patientToken = trim((string) ($validated['patient_id'] ?? ''));
        $injuryToken = trim((string) ($validated['injury_id'] ?? ''));
        $search = trim((string) ($validated['search'] ?? ''));

        $result = $action->execute(new ListExerciseSessionUsagePayloadData(
            panel: ExerciseApiPanel::Physio,
            query: new ListExerciseSessionUsageData(
                exerciseId: (int) $record->id,
                page: (int) ($validated['page'] ?? 1),
                perPage: 25,
                maxPages: 100,
                search: $search !== '' ? $search : null,
                patientUserId: $patientToken !== '' ? EncryptedId::decode($patientToken) : null,
                injuryId: $injuryToken !== '' ? EncryptedId::decode($injuryToken) : null,
                datePreset: ExerciseApiRequest::datePreset($validated['date_preset'] ?? 'all'),
                dateFrom: filled($validated['date_from'] ?? null) ? (string) $validated['date_from'] : null,
                dateTo: filled($validated['date_to'] ?? null) ? (string) $validated['date_to'] : null,
                injuryTherapistUserId: (int) $user->id,
            ),
        ));

        return new JsonResponse(['data' => PhysioExerciseUsageData::forResult($result, request())]);
    }

    private function visibleExercise(string $encrypted, ExerciseRepository $exercises, User $user): Exercise
    {
        $record = $exercises->findForPhysioDetails(EncryptedId::decode($encrypted));
        abort_if($record === null || ! $user->can('view', $record), 404);

        return $record;
    }

    private function ownedExercise(string $encrypted, ExerciseRepository $exercises): Exercise
    {
        $record = $exercises->findById(EncryptedId::decode($encrypted));
        abort_if($record === null, 404);

        return $record;
    }

    /**
     * The form fields are trimmed and `is_active` read as a boolean before validation.
     *
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, mixed>
     */
    private function validatedWrite(Request $request, array $rules): array
    {
        $request->merge(ExercisePayloadNormalizer::normalize(
            [...$request->except(['documents', 'file']), 'is_active' => $request->boolean('is_active')],
            mapChoicesToNull: false,
        ));

        return $request->validate($rules, ExerciseLibraryRules::physioMessages());
    }

    /**
     * @param  Closure(): ExerciseVisibilityChangeData  $write
     */
    private function visibility(Closure $write): JsonResponse
    {
        try {
            $change = $write();
        } catch (AuthorizationException|InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['exercise' => $exception->getMessage()]);
        }

        return MutationResultResource::of($change->toArray());
    }

    private function guardRate(string $method, int $max): void
    {
        if (! ExerciseRateLimiter::attemptApi($method, $max, 60)) {
            abort(429, 'Too many requests. Please wait a moment and try again.');
        }
    }
}
