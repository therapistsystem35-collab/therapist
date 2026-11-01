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
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseDocumentCap;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Exercises\Support\ExercisePinOrder;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Users\Models\User;
use App\Filament\Concerns\MapsExerciseDocumentRows;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Physio exercise library and exercise details.
 */
final class PhysioExerciseController
{
    use MapsExerciseDocumentRows;

    public function index(Request $request, ListExerciseLibraryAction $action): JsonResponse
    {
        $user = $this->therapist($request);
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
        $result['data'] = array_map(fn (array $row): array => $this->publicCard($row), $result['data']);
        $result['pinned_count'] = ExercisePinOrder::countForTherapist((int) $user->id);
        $result['catalog'] = $this->catalog();

        return response()->json($result);
    }

    public function store(Request $request, CreateExerciseAction $action): JsonResponse
    {
        $user = $this->therapist($request);
        Gate::authorize('create', Exercise::class);
        $this->guardRate('createExercise', 30);

        $validated = Validator::make(
            $this->payload($request),
            array_merge(ExerciseFormRules::physioPayloadRules(), [
                'documents' => ['nullable', 'array', 'max:'.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE],
                'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
            ]),
            $this->messages(),
        )->validate();

        $exercise = $action->execute(ExercisePayloadNormalizer::toCreateData(
            $validated,
            userId: (int) $user->id,
            isDefault: false,
        ));
        $warning = $this->storeDocuments($exercise, $request->file('documents', []) ?? [], $user);

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $exercise->id),
                'name' => (string) $exercise->name,
                'warning' => $warning,
            ],
        ], 201);
    }

    public function show(string $exercise, ExerciseRepository $exercises): JsonResponse
    {
        $user = $this->therapist(request());
        $record = $this->visibleExercise($exercise, $exercises, $user);
        $row = ExerciseLibraryRowPresenter::toPhysioDetailsArray($record, (int) $user->id);
        $legacy = ExerciseFormRules::offCatalogChoices($record->only(ExerciseFormRules::CHOICE_COLUMNS));

        return response()->json([
            'data' => [
                ...$this->publicCard($row),
                'desc' => (string) ($row['desc'] ?? ''),
                'instructions' => (string) ($row['instructions'] ?? ''),
                'video_url' => (string) ($row['video_url'] ?? ''),
                'body_area_label' => is_string($row['body_area'] ?? null) && $row['body_area'] !== '' ? ExerciseBodyAreas::label($row['body_area']) : null,
                'difficulty_label' => is_string($row['difficulety_klevel'] ?? null) && $row['difficulety_klevel'] !== '' ? ExerciseDifficultyLevels::label($row['difficulety_klevel']) : null,
                'target_muscle_label' => is_string($row['target_munscle'] ?? null) && $row['target_munscle'] !== '' ? ExerciseTargetMuscles::label($row['target_munscle']) : null,
                'instruction_steps' => $this->instructionSteps((string) ($row['instructions'] ?? '')),
                'documents' => $this->publicDocuments($record->documents),
                'legacy' => $legacy,
                'catalog' => $this->catalog($legacy),
                'edit' => $this->editBag($row),
            ],
        ]);
    }

    public function update(Request $request, string $exercise, ExerciseRepository $exercises, UpdateExerciseAction $action): JsonResponse
    {
        $user = $this->therapist($request);
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('updateExercise', 30);

        $validated = Validator::make(
            $this->payload($request),
            ExerciseFormRules::physioPayloadRules($record->only(ExerciseFormRules::CHOICE_COLUMNS)),
            $this->messages(),
        )->validate();

        $updated = $action->execute(ExercisePayloadNormalizer::toUpdateData(
            $validated,
            id: (int) $record->id,
            userId: (int) $user->id,
            isDefault: false,
        ));

        return response()->json([
            'data' => [
                'name' => (string) $updated->name,
                'exercise' => $this->publicCard(ExerciseLibraryRowPresenter::toPhysioDetailsArray($updated, (int) $user->id)),
            ],
        ]);
    }

    public function destroy(string $exercise, ExerciseRepository $exercises, DeleteExerciseAction $action): JsonResponse
    {
        $this->therapist(request());
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('delete', $record);

        try {
            $action->execute((int) $record->id);
        } catch (ExerciseCannotBeDeleted $exception) {
            throw ValidationException::withMessages(['exercise' => $exception->getMessage()]);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return response()->json(['data' => ['deleted' => true, 'name' => (string) $record->name]]);
    }

    public function pin(string $exercise, ExerciseRepository $exercises): JsonResponse
    {
        $user = $this->therapist(request());
        $this->guardRate('togglePin', 30);
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $wasPinned = ExercisePinOrder::isPinned((int) $user->id, (int) $record->id);

        try {
            if ($wasPinned) {
                app(UnpinExerciseAction::class)->execute(new UnpinExerciseData(
                    exerciseId: (int) $record->id,
                    therapistUserId: (int) $user->id,
                ));
            } else {
                app(PinExerciseAction::class)->execute(new PinExerciseData(
                    exerciseId: (int) $record->id,
                    therapistUserId: (int) $user->id,
                ));
            }
        } catch (ExercisePinLimitExceededException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => [
            'is_pinned' => ! $wasPinned,
            'pinned_count' => ExercisePinOrder::countForTherapist((int) $user->id),
        ]]);
    }

    public function active(Request $request, string $exercise): JsonResponse
    {
        $user = $this->therapist($request);
        $this->guardRate('setExerciseActive', 60);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        return $this->visibility(fn () => app(SetExerciseVisibilityAction::class)->execute(
            new SetExerciseVisibilityData((int) $user->id, EncryptedId::decode($exercise), (bool) $validated['is_active']),
        ));
    }

    public function activeMany(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        $this->guardRate('setSelectedExercisesActive', 20);
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string'],
            'is_active' => ['required', 'boolean'],
        ]);
        $ids = array_map(static fn (string $id): int => EncryptedId::decode($id), $validated['ids']);

        return $this->visibility(fn () => app(SetExerciseVisibilityForManyAction::class)->execute(
            new SetExerciseVisibilityForManyData((int) $user->id, $ids, (bool) $validated['is_active']),
        ));
    }

    public function previewActive(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        $this->guardRate('previewFilteredExercisesActive', 60);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $change = app(SetExerciseVisibilityForFilterAction::class)->preview(
            (int) $user->id,
            ExerciseLibraryQueryData::fromPhysioInput($request->all()),
            (bool) $validated['is_active'],
        );

        return response()->json(['data' => $change->toArray()]);
    }

    public function activeFiltered(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        $this->guardRate('setFilteredExercisesActive', 10);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        return $this->visibility(fn () => app(SetExerciseVisibilityForFilterAction::class)->execute(
            new SetExerciseVisibilityForFilterData(
                (int) $user->id,
                ExerciseLibraryQueryData::fromPhysioInput($request->all()),
                (bool) $validated['is_active'],
            ),
        ));
    }

    public function storeDocument(Request $request, string $exercise, ExerciseRepository $exercises, UploadExerciseDocumentFileAction $action): JsonResponse
    {
        $user = $this->therapist($request);
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('uploadExerciseDocument', 30);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ], [
            'file.required' => 'Please choose a file to upload.',
            'file.mimes' => 'Only PDF, JPEG, PNG, and WebP files are allowed.',
            'file.max' => 'File size may not exceed 20MB.',
        ]);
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
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => ['uploaded' => true]], 201);
    }

    public function destroyDocument(string $exercise, string $document, ExerciseRepository $exercises, ExerciseDocumentService $documents, DeleteExerciseDocumentFileAction $action): JsonResponse
    {
        $user = $this->therapist(request());
        $record = $this->ownedExercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('deleteExerciseDocument', 30);
        $documentId = EncryptedId::decode($document);
        $row = $documents->findById($documentId);
        abort_unless($row !== null && (int) $row->exercise_id === (int) $record->id, 404);
        $action->execute(new DeleteExerciseDocumentData(documentId: $documentId, deletedBy: (int) $user->id));

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function usage(Request $request, string $exercise, ExerciseRepository $exercises, ListExerciseSessionUsageAction $action): JsonResponse
    {
        $user = $this->therapist($request);
        $record = $this->visibleExercise($exercise, $exercises, $user);
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'patient_id' => ['sometimes', 'nullable', 'string'],
            'injury_id' => ['sometimes', 'nullable', 'string'],
            'date_preset' => ['sometimes', 'nullable', 'string', 'max:20'],
            'date_from' => ['sometimes', 'nullable', 'date'],
            'date_to' => ['sometimes', 'nullable', 'date'],
        ]);
        $patientToken = trim((string) ($validated['patient_id'] ?? ''));
        $injuryToken = trim((string) ($validated['injury_id'] ?? ''));

        $result = $action->execute(new ListExerciseSessionUsagePayloadData(
            panel: ExerciseApiPanel::Physio,
            query: new ListExerciseSessionUsageData(
                exerciseId: (int) $record->id,
                page: (int) ($validated['page'] ?? 1),
                perPage: 25,
                maxPages: 100,
                search: ($search = trim((string) ($validated['search'] ?? ''))) !== '' ? $search : null,
                patientUserId: $patientToken !== '' ? EncryptedId::decode($patientToken) : null,
                injuryId: $injuryToken !== '' ? EncryptedId::decode($injuryToken) : null,
                datePreset: \App\Domains\Exercises\Support\ExerciseApiRequest::datePreset($validated['date_preset'] ?? 'all'),
                dateFrom: filled($validated['date_from'] ?? null) ? (string) $validated['date_from'] : null,
                dateTo: filled($validated['date_to'] ?? null) ? (string) $validated['date_to'] : null,
                injuryTherapistUserId: (int) $user->id,
            ),
        ));

        $result['rows'] = array_map(static function (array $row): array {
            $row['id'] = EncryptedId::encode((int) $row['session_exercise_id']);
            unset($row['session_exercise_id'], $row['session_id'], $row['injury_id'], $row['patient_user_id']);

            return $row;
        }, $result['rows']);
        $result['patient_filter_options'] = array_map(static function (array $option): array {
            return ['id' => EncryptedId::encode((int) $option['user_id']), 'label' => $option['label']];
        }, $result['patient_filter_options'] ?? []);
        $result['injury_filter_options'] = array_map(static function (array $option): array {
            return ['id' => EncryptedId::encode((int) $option['injury_id']), 'label' => $option['label']];
        }, $result['injury_filter_options'] ?? []);

        return response()->json(['data' => $result]);
    }

    private function therapist(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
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
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function publicCard(array $row): array
    {
        $id = EncryptedId::encode((int) $row['id']);
        unset($row['id'], $row['user_id'], $row['session_exercise_count']);
        $row['id'] = $id;

        return $row;
    }

    /**
     * @param  array<string, string>  $legacy
     * @return array<string, mixed>
     */
    private function catalog(array $legacy = []): array
    {
        return [
            'body_areas' => ExerciseBodyAreas::options(),
            'target_muscles' => ExerciseTargetMuscles::options(),
            'difficulties' => ExerciseDifficultyLevels::options(),
            'legacy' => $legacy,
            'not_specified' => ExerciseFormRules::NOT_SPECIFIED,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function editBag(array $row): array
    {
        $choice = static function (mixed $value): string {
            $text = trim((string) ($value ?? ''));

            return $text === '' ? ExerciseFormRules::NOT_SPECIFIED : $text;
        };

        return [
            'name' => (string) ($row['name'] ?? ''),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'target_munscle' => $choice($row['target_munscle'] ?? null),
            'body_area' => $choice($row['body_area'] ?? null),
            'difficulety_klevel' => $choice($row['difficulety_klevel'] ?? null),
            'equipment_needed' => (string) ($row['equipment_needed'] ?? ''),
            'is_active' => (bool) ($row['is_active'] ?? true),
        ];
    }

    /**
     * @return list<string>
     */
    private function instructionSteps(string $instructions): array
    {
        $raw = trim($instructions);
        if ($raw === '') {
            return [];
        }

        return collect(preg_split('/\r\n|\r|\n+/', $raw) ?: [])
            ->map(static fn (string $line): string => trim($line))
            ->map(static fn (string $line): string => preg_replace('/^\d+[\).\-\:\s]+/', '', $line) ?? $line)
            ->filter(static fn (string $line): bool => $line !== '')
            ->values()
            ->all();
    }

    /**
     * @param  iterable<int, mixed>  $documents
     * @return list<array<string, mixed>>
     */
    private function publicDocuments(iterable $documents): array
    {
        return array_map(static function (array $row): array {
            $row['id'] = EncryptedId::encode((int) $row['id']);

            return $row;
        }, $this->mapExerciseDocuments($documents));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $payload = $request->except(['documents', 'file']);
        $payload['is_active'] = $request->boolean('is_active');

        return ExercisePayloadNormalizer::normalize($payload, mapChoicesToNull: false);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        $messages = [];

        foreach (ExerciseFormRules::messages('exercise') as $key => $message) {
            $messages[substr($key, strlen('exercise.'))] = $message;
        }

        $messages['documents.max'] = 'You can attach at most '.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE.' files.';
        $messages['documents.*.mimes'] = 'Only PDF, JPEG, PNG, and WebP files are allowed.';
        $messages['documents.*.max'] = 'Each attachment may not exceed 20 MB.';

        return $messages;
    }

    /**
     * @param  array<int, UploadedFile>|UploadedFile|null  $files
     */
    private function storeDocuments(Exercise $exercise, array|UploadedFile|null $files, User $user): ?string
    {
        $uploads = $files instanceof UploadedFile ? [$files] : (is_array($files) ? $files : []);
        if ($uploads === []) {
            return null;
        }

        $profile = $user->therapistProfile;
        if ($profile === null) {
            return 'Therapist profile is required to upload attachments.';
        }

        $action = app(UploadExerciseDocumentFileAction::class);

        foreach ($uploads as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            try {
                $action->execute(new UploadExerciseDocumentFileData(
                    exerciseId: (int) $exercise->id,
                    uploadedBy: (int) $user->id,
                    file: $file,
                    category: ExerciseDocumentCategoryResolver::resolve((string) $file->getMimeType(), (string) $file->getClientOriginalExtension()),
                    uploaderIsAdmin: false,
                    therapistProfileId: (int) $profile->id,
                ));
            } catch (StorageQuotaExceededException|UploadRateLimitException|InvalidArgumentException $exception) {
                return $exception->getMessage();
            }
        }

        return null;
    }

    /**
     * @param  \Closure(): \App\Domains\Exercises\DTO\ExerciseVisibilityChangeData  $write
     */
    private function visibility(\Closure $write): JsonResponse
    {
        try {
            $change = $write();
        } catch (AuthorizationException|InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $change->toArray()]);
    }

    private function guardRate(string $method, int $max): void
    {
        if (! ExerciseRateLimiter::attemptLivewire($method, $max, 60)) {
            abort(429, 'Too many requests. Please wait a moment and try again.');
        }
    }
}
