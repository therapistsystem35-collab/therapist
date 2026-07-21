<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseDocumentCap;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Exercises extends Page
{
    use HandlesPhysioExerciseWrite;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;
    use WithFileUploads;

    private const int PER_PAGE = ExerciseLibraryQueryData::DEFAULT_PER_PAGE;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'Exercises';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'exercises';

    protected string $view = 'filament.physio.pages.exercises';

    /**
     * First page of exercise cards (server-paginated).
     *
     * @var list<array<string, mixed>>
     */
    public array $libraryRows = [];

    /**
     * @var array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool}
     */
    public array $libraryMeta = [
        'current_page' => 1,
        'last_page' => 1,
        'per_page' => self::PER_PAGE,
        'total' => 0,
        'has_more' => false,
    ];

    /**
     * @var array{
     *     total: int,
     *     defaultLibrary: int,
     *     myCustom: int,
     *     myActive: int,
     *     myInactive: int,
     * }
     */
    public array $libraryStats = [
        'total' => 0,
        'defaultLibrary' => 0,
        'myCustom' => 0,
        'myActive' => 0,
        'myInactive' => 0,
    ];

    /**
     * @var array{
     *   name: string,
     *   desc: string,
     *   instructions: string,
     *   video_url: string,
     *   target_munscle: string,
     *   body_area: string,
     *   difficulety_klevel: string,
     *   equipment_needed: string,
     *   is_active: bool
     * }
     */
    public array $createData = [
        'name' => '',
        'desc' => '',
        'instructions' => '',
        'video_url' => '',
        'target_munscle' => 'Not specified',
        'body_area' => 'Not specified',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'is_active' => true,
    ];

    /**
     * Optional image/PDF attachments uploaded with a new exercise (max 5).
     *
     * @var list<TemporaryUploadedFile>|array<int, mixed>
     */
    public array $createDocuments = [];

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getBodyAreaOptions(): array
    {
        return ExerciseBodyAreas::options();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getTargetMuscleOptions(): array
    {
        return ExerciseTargetMuscles::options();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getDifficultyLevelOptions(): array
    {
        return ExerciseDifficultyLevels::options();
    }

    public function mount(IExerciseRepository $exerciseRepository): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Exercise::class);

        $therapistUserId = (int) auth()->id();
        $query = new ExerciseLibraryQueryData(
            page: 1,
            perPage: self::PER_PAGE,
        );
        $paginator = $exerciseRepository->paginateForPhysioTherapist($therapistUserId, $query);

        $this->libraryRows = $this->mapPhysioLibraryRows($paginator->getCollection());
        $this->libraryMeta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ];
        $this->libraryStats = $exerciseRepository->physioLibraryStats($therapistUserId);
    }

    public function getTitle(): string
    {
        return 'Exercises';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'createDocuments')) {
            $this->validateOnly($propertyName, $this->createDocumentRules(), $this->messages());

            return;
        }

        if (! str_starts_with($propertyName, 'createData.')) {
            return;
        }

        $this->validateOnly($propertyName, $this->createOnlyRules(), $this->messages());
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = [
            'name' => '',
            'desc' => '',
            'instructions' => '',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
        ];
        $this->createDocuments = [];
    }

    public function submitCreateExercise(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->authorize('create', Exercise::class);

        $validated = $this->validate($this->createSubmitRules(), $this->messages());
        $data = $validated['createData'];
        $payload = $this->prepareExercisePayload($data);

        $dto = new CreateExerciseData(
            name: trim((string) $payload['name']),
            desc: $this->trimmedOrNull(isset($payload['desc']) ? (string) $payload['desc'] : null),
            instructions: $this->trimmedOrNull(isset($payload['instructions']) ? (string) $payload['instructions'] : null),
            targetMuscle: $this->mapNotSpecifiedToNull((string) $payload['target_munscle']),
            bodyArea: $this->mapNotSpecifiedToNull((string) $payload['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull((string) $payload['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull(isset($payload['equipment_needed']) ? (string) $payload['equipment_needed'] : null),
            videoUrl: $this->trimmedOrNull(isset($payload['video_url']) ? (string) $payload['video_url'] : null),
            userId: (int) auth()->id(),
            isActive: (bool) $payload['is_active'],
            isDefault: false,
        );

        $exercise = app(CreateExerciseAction::class)->execute($dto);
        $uploadError = $this->uploadCreateDocumentsForExercise((int) $exercise->id);
        $exerciseRow = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) auth()->id());

        if ($uploadError !== null) {
            $this->notifyError($exercise->name.' was saved, but an attachment failed: '.$uploadError);
        } else {
            $this->notifySuccess($exercise->name.' was saved to your library.');
        }

        $this->resetCreateForm();
        $this->dispatch('exercise-created', exercise: $exerciseRow);
        $this->dispatch('close-create-exercise-modal');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function createExercise(array $payload): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('createExercise', 30, 60)) {
            $message = 'Too many exercise create requests. Please wait a moment and try again.';
            $this->notifyError($message);

            return ['ok' => false, 'error' => $message];
        }

        $this->authorize('create', Exercise::class);

        $payload = $this->prepareExercisePayload($payload);

        try {
            $validated = Validator::make($payload, $this->exercisePayloadRules())->validate();
        } catch (ValidationException $exception) {
            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';
            $this->notifyError($first);

            return ['ok' => false, 'error' => $first];
        }

        $dto = new CreateExerciseData(
            name: trim($validated['name']),
            desc: $this->trimmedOrNull($validated['desc'] ?? null),
            instructions: $this->trimmedOrNull($validated['instructions'] ?? null),
            targetMuscle: $this->mapNotSpecifiedToNull($validated['target_munscle']),
            bodyArea: $this->mapNotSpecifiedToNull($validated['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull($validated['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull($validated['equipment_needed'] ?? null),
            videoUrl: $this->trimmedOrNull($validated['video_url'] ?? null),
            userId: (int) auth()->id(),
            isActive: (bool) $validated['is_active'],
            isDefault: false,
        );

        try {
            $exercise = app(CreateExerciseAction::class)->execute($dto);
        } catch (\Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            $this->notifyError($body);

            return ['ok' => false, 'error' => $body];
        }

        $this->notifySuccess($exercise->name.' was saved to your library.');

        return [
            'ok' => true,
            'exercise' => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) auth()->id()),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function updateExercise(int $id, array $payload): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('updateExercise', 30, 60)) {
            $message = 'Too many exercise update requests. Please wait a moment and try again.';
            $this->notifyError($message);

            return ['ok' => false, 'error' => $message];
        }

        return $this->updatePhysioExercise($id, $payload);
    }

    public function notifyClientError(string $message): void
    {
        $this->notifyError($message);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Exercise>  $exercises
     * @return list<array<string, mixed>>
     */
    private function mapPhysioLibraryRows($exercises): array
    {
        $therapistUserId = (int) auth()->id();

        return $exercises
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [];
        foreach ($this->exercisePayloadRules() as $key => $ruleSet) {
            $rules['createData.'.$key] = $ruleSet;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'createData.name.required' => 'Exercise name is required.',
            'createData.name.max' => 'Exercise name must be at most 255 characters.',
            'createData.desc.max' => 'Description must be at most 5000 characters.',
            'createData.instructions.max' => 'Instructions are too long.',
            'createData.video_url.url' => 'Video URL must be a valid URL.',
            'createData.video_url.max' => 'Video URL must be at most 2048 characters.',
            'createData.target_munscle.required' => 'Please choose a target muscle.',
            'createData.target_munscle.in' => 'Invalid target muscle.',
            'createData.body_area.required' => 'Please choose a body area.',
            'createData.body_area.in' => 'Invalid body area.',
            'createData.difficulety_klevel.required' => 'Please choose a difficulty level.',
            'createData.difficulety_klevel.in' => 'Invalid difficulty level.',
            'createData.equipment_needed.max' => 'Equipment field must be at most 255 characters.',
            'createData.is_active.required' => 'Please choose exercise status.',
            'createDocuments.max' => 'You can attach at most '.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE.' files.',
            'createDocuments.*.file' => 'Each attachment must be a valid file.',
            'createDocuments.*.mimes' => 'Only PDF, JPEG, PNG, and WebP files are allowed.',
            'createDocuments.*.max' => 'Each attachment may not exceed 25 MB.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'createData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function createDocumentRules(): array
    {
        return [
            'createDocuments' => ['nullable', 'array', 'max:'.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE],
            'createDocuments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createSubmitRules(): array
    {
        return array_merge($this->createOnlyRules(), $this->createDocumentRules());
    }

    /**
     * Upload optional create-modal attachments after the exercise row exists.
     *
     * @return string|null First upload error message, or null on full success / no files
     */
    private function uploadCreateDocumentsForExercise(int $exerciseId): ?string
    {
        $files = array_values(array_filter(
            $this->createDocuments,
            static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile,
        ));

        if ($files === []) {
            return null;
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            return 'Therapist profile is required to upload attachments.';
        }

        $uploadAction = app(UploadExerciseDocumentFileAction::class);
        $uploadedBy = (int) auth()->id();
        $therapistProfileId = (int) $therapistProfile->id;

        foreach ($files as $file) {
            $category = ExerciseDocumentCategoryResolver::resolve(
                (string) $file->getMimeType(),
                (string) $file->getClientOriginalExtension(),
            );

            try {
                $uploadAction->execute(new UploadExerciseDocumentFileData(
                    exerciseId: $exerciseId,
                    uploadedBy: $uploadedBy,
                    file: $file,
                    category: $category,
                    uploaderIsAdmin: false,
                    therapistProfileId: $therapistProfileId,
                ));
            } catch (StorageQuotaExceededException|UploadRateLimitException|InvalidArgumentException $exception) {
                return $exception->getMessage();
            }
        }

        return null;
    }

}
