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
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Filament\Concerns\MapsExerciseDocumentRows;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin exercise library and detail (Filament Exercises + ExerciseDetails).
 */
final class AdminExerciseController
{
    use MapsExerciseDocumentRows;

    public function index(Request $request, ListExerciseLibraryAction $action): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'body_area' => ['sometimes', 'nullable', 'string', 'max:255'],
            'difficulty' => ['sometimes', 'nullable', 'string', 'max:255'],
            'active_status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'default_filter' => ['sometimes', 'string', 'in:all,default,custom'],
        ]);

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

        $result['data'] = array_map(fn (array $row): array => $this->publicCard($row), $result['data']);

        return response()->json($result);
    }

    public function options(TherapistUserSelectRepository $therapists): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        return response()->json([
            'data' => [
                'therapists' => $this->publicTherapists($this->therapistOptions($therapists)),
                'body_areas' => ExerciseBodyAreas::values(),
                'difficulties' => ExerciseDifficultyLevels::values(),
                'target_muscles' => ExerciseTargetMuscles::values(),
                'not_specified' => ExerciseFormRules::NOT_SPECIFIED,
            ],
        ]);
    }

    public function store(Request $request, CreateExerciseAction $action): JsonResponse
    {
        Gate::authorize('create', Exercise::class);
        $this->guardRate('createExercise');

        $resolved = $this->validatedWrite($request->all(), forUpdate: false);
        $exercise = $action->execute(ExercisePayloadNormalizer::toCreateData(
            $resolved['validated'],
            userId: $resolved['user_id'],
            isDefault: (bool) $resolved['validated']['is_default'],
        ));

        return response()->json(['data' => ['id' => EncryptedId::encode((int) $exercise->id)]], 201);
    }

    public function show(string $exercise, ExerciseRepository $exercises, TherapistUserSelectRepository $therapists): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('view', $record);
        $row = ExerciseLibraryRowPresenter::toAdminDetailsArray($record);
        $options = $this->therapistOptions($therapists);

        return response()->json([
            'data' => [
                ...$this->publicCard($row),
                'desc' => (string) ($row['desc'] ?? ''),
                'instructions' => (string) ($row['instructions'] ?? ''),
                'video_url' => (string) ($row['video_url'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
                'updated_at' => $row['updated_at'] ?? null,
                'owner_label' => $row['creater_owner_label'],
                'documents' => $this->publicDocuments($record->documents),
                'edit' => $this->editBag($row, $options),
                'options' => [
                    'therapists' => $this->publicTherapists($options),
                    'body_areas' => ExerciseBodyAreas::mergeWithExtras($this->extra($row['body_area'] ?? null)),
                    'difficulties' => ExerciseDifficultyLevels::mergeWithExtras($this->extra($row['difficulety_klevel'] ?? null)),
                    'target_muscles' => ExerciseTargetMuscles::mergeWithExtras($this->extra($row['target_munscle'] ?? null)),
                    'not_specified' => ExerciseFormRules::NOT_SPECIFIED,
                ],
            ],
        ]);
    }

    public function update(Request $request, string $exercise, ExerciseRepository $exercises, UpdateExerciseAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('updateExercise');

        $resolved = $this->validatedWrite($request->all(), forUpdate: true, current: $record);
        $action->execute(ExercisePayloadNormalizer::toUpdateData(
            $resolved['validated'],
            id: (int) $record->id,
            userId: $resolved['user_id'],
            isDefault: (bool) $resolved['validated']['is_default'],
        ));

        return response()->json(['data' => ['updated' => true]]);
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

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function usage(Request $request, string $exercise, ExerciseRepository $exercises, ListExerciseSessionUsageAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('view', $record);
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'therapist_id' => ['sometimes', 'nullable', 'string'],
        ]);
        $therapistToken = trim((string) ($validated['therapist_id'] ?? ''));
        $therapistId = $therapistToken !== '' ? EncryptedId::decode($therapistToken) : null;

        $result = $action->execute(new ListExerciseSessionUsagePayloadData(
            panel: ExerciseApiPanel::Admin,
            query: new ListExerciseSessionUsageData(
                exerciseId: (int) $record->id,
                page: (int) ($validated['page'] ?? 1),
                perPage: 50,
                maxPages: 100,
                search: ($search = trim((string) ($validated['search'] ?? ''))) !== '' ? $search : null,
                therapistId: $therapistId,
            ),
        ));

        $result['rows'] = array_map(static function (array $row): array {
            return [
                'therapist_name' => $row['therapist_name'],
                'date' => $row['date'],
            ];
        }, $result['rows']);
        $result['therapist_filter_options'] = array_map(static function (array $option): array {
            return [
                'id' => EncryptedId::encode((int) $option['user_id']),
                'label' => $option['label'],
            ];
        }, $result['therapist_filter_options'] ?? []);
        unset($result['patient_filter_options'], $result['injury_filter_options']);

        return response()->json(['data' => $result]);
    }

    public function storeDocument(Request $request, string $exercise, ExerciseRepository $exercises, UploadExerciseDocumentFileAction $action): JsonResponse
    {
        $record = $this->exercise($exercise, $exercises);
        Gate::authorize('update', $record);
        $this->guardRate('uploadExerciseDocument');

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ]);
        /** @var UploadedFile $file */
        $file = $validated['file'];

        $action->execute(new UploadExerciseDocumentFileData(
            exerciseId: (int) $record->id,
            uploadedBy: (int) auth()->id(),
            file: $file,
            category: ExerciseDocumentCategoryResolver::resolve((string) $file->getMimeType(), (string) $file->getClientOriginalExtension()),
            uploaderIsAdmin: true,
        ));

        return response()->json(['data' => ['uploaded' => true]], 201);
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

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function exercise(string $encrypted, ExerciseRepository $exercises): Exercise
    {
        $record = $exercises->findForAdminDetails(EncryptedId::decode($encrypted));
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
     * @return list<array{id: string, label: string, user_id: int}>
     */
    private function therapistOptions(TherapistUserSelectRepository $therapists): array
    {
        return array_map(static function (array $row): array {
            return [
                'id' => EncryptedId::encode((int) $row['user_id']),
                'label' => (string) $row['label'],
                'user_id' => (int) $row['user_id'],
            ];
        }, $therapists->allTherapistsForAdminSelectOrderedByLabel());
    }

    /**
     * @param  list<array{id: string, label: string, user_id: int}>  $therapists
     * @return list<array{id: string, label: string}>
     */
    private function publicTherapists(array $therapists): array
    {
        return array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'label' => $row['label'],
        ], $therapists);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array{id: string, label: string, user_id: int}>  $therapists
     * @return array<string, mixed>
     */
    private function editBag(array $row, array $therapists): array
    {
        $ownerId = isset($row['user_id']) ? (int) $row['user_id'] : null;
        $authId = auth()->id() !== null ? (int) auth()->id() : null;
        $type = 'me';
        $therapistId = '';
        $other = '';

        if ($ownerId !== null && $ownerId !== $authId) {
            $match = collect($therapists)->firstWhere('user_id', $ownerId);
            if (is_array($match)) {
                $type = 'therapist';
                $therapistId = (string) $match['id'];
            } else {
                $type = 'other';
                $other = (string) ($row['creater_owner_label'] ?? '');
            }
        }

        $placeholder = static function (mixed $value): string {
            $text = trim((string) ($value ?? ''));

            return $text !== '' ? $text : ExerciseFormRules::NOT_SPECIFIED;
        };

        return [
            'name' => (string) ($row['name'] ?? ''),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'target_munscle' => $placeholder($row['target_munscle'] ?? null),
            'body_area' => $placeholder($row['body_area'] ?? null),
            'difficulety_klevel' => $placeholder($row['difficulety_klevel'] ?? null),
            'equipment_needed' => (string) ($row['equipment_needed'] ?? ''),
            'creater_type' => $type,
            'creater_therapist_id' => $therapistId,
            'creater_other_label' => $other,
            'is_active' => (bool) ($row['is_active'] ?? true),
            'is_default' => $type === 'me' ? true : ($type === 'therapist' ? false : (bool) ($row['is_default'] ?? false)),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{validated: array<string, mixed>, user_id: int|null}
     */
    private function validatedWrite(array $payload, bool $forUpdate, ?Exercise $current = null): array
    {
        $payload = ExercisePayloadNormalizer::normalize($payload, mapChoicesToNull: true);
        $type = strtolower(trim((string) ($payload['creater_type'] ?? 'me')));
        $payload['creater_type'] = $type;
        $payload['is_active'] = array_key_exists('is_active', $payload)
            ? (bool) $payload['is_active']
            : true;

        if ($type === 'therapist') {
            $therapistToken = trim((string) ($payload['creater_therapist_id'] ?? ''));
            $payload['creater_therapist_user_id'] = $therapistToken !== '' ? EncryptedId::decode($therapistToken) : null;
            $payload['is_default'] = false;
        } elseif ($type === 'me') {
            $payload['creater_therapist_user_id'] = null;
            $payload['is_default'] = true;
        } else {
            $payload['creater_therapist_user_id'] = null;
            $payload['is_default'] = (bool) ($payload['is_default'] ?? false);
        }

        $types = $forUpdate ? ['me', 'therapist', 'other'] : ['me', 'therapist'];
        $stored = $current?->only(ExerciseFormRules::CHOICE_COLUMNS) ?? [];
        $validated = Validator::make($payload, array_merge(ExerciseFormRules::adminPayloadRules($stored), [
            'creater_type' => ['required', Rule::in($types)],
            'creater_therapist_user_id' => ['nullable', 'integer', 'required_if:creater_type,therapist', Rule::exists('therapist_profiles', 'user_id')],
        ]))->validate();

        $userId = match ($validated['creater_type']) {
            'me' => auth()->id() !== null ? (int) auth()->id() : null,
            'therapist' => (int) $validated['creater_therapist_user_id'],
            'other' => $current?->user_id !== null ? (int) $current->user_id : null,
            default => null,
        };

        return ['validated' => $validated, 'user_id' => $userId];
    }

    /**
     * @return list<string>
     */
    private function extra(mixed $value): array
    {
        $text = trim((string) ($value ?? ''));

        return $text !== '' ? [$text] : [];
    }

    private function guardRate(string $method): void
    {
        if (! ExerciseRateLimiter::attemptLivewire($method, 30, 60)) {
            abort(429, 'Too many requests. Please wait a moment and try again.');
        }
    }
}
