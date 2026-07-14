<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Filament\Admin\Concerns\HandlesAdminExercisePayload;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class Exercises extends Page
{
    use HandlesAdminExercisePayload;

    private const int PER_PAGE = ExerciseLibraryQueryData::DEFAULT_PER_PAGE;

    /**
     * Current page of exercise cards (server-paginated).
     *
     * @var list<array<string, mixed>>
     */
    public array $exerciseCardRows = [];

    /**
     * @var array{
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     default_library: int,
     *     with_images: int,
     * }
     */
    public array $adminExerciseStats = [];

    /**
     * @var array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>}
     */
    public array $adminExerciseFilterOptions = [];

    /**
     * Pagination meta for the Alpine list (filtered total, not just the current page length).
     *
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
     * @var list<array{user_id: int, label: string}>
     */
    public array $adminExerciseCreaterTherapists = [];

    /** @var array<string, mixed> */
    public array $createData = [];

    public ?int $editingExerciseId = null;

    /** @var array<string, mixed> */
    public array $editData = [];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Library';

    protected string $view = 'filament.admin.pages.exercises';

    protected static ?string $title = 'Exercises';

    protected static ?int $navigationSort = 13;

    public function mount(
        IExerciseRepository $exerciseRepository,
        ITherapistUserSelectRepository $therapistUserSelectRepository,
    ): void {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->authorize('viewAny', Exercise::class);

        $this->adminExerciseCreaterTherapists = $therapistUserSelectRepository->allTherapistsForAdminSelectOrderedByLabel();
        $this->adminExerciseFilterOptions = [
            'body_areas' => ExerciseBodyAreas::values(),
            'difficulties' => ExerciseDifficultyLevels::values(),
            'target_muscles' => ExerciseTargetMuscles::values(),
        ];
        $this->resetCreateData();
        $this->resetEditData();
        $this->refreshExerciseLibrary($exerciseRepository);
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, int|string>
     */
    public function adminExerciseFormLimits(): array
    {
        return $this->adminExerciseFormLimitsForView();
    }

    protected function rules(): array
    {
        $base = $this->adminExercisePayloadRules();
        $createrCreate = $this->adminExerciseCreaterRules(false);
        $createrEdit = $this->adminExerciseCreaterRules(true);

        $rules = [];

        foreach ($base as $field => $fieldRules) {
            $rules['createData.'.$field] = $fieldRules;
            $rules['editData.'.$field] = $fieldRules;
        }

        foreach ($createrCreate as $field => $fieldRules) {
            $rules['createData.'.$field] = $fieldRules;
        }

        foreach ($createrEdit as $field => $fieldRules) {
            $rules['editData.'.$field] = $fieldRules;
        }

        return $rules;
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'createData.')
            || str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName);
        }

        if ($propertyName === 'createData.creater_type') {
            $this->syncCreaterTypeSideEffects('createData');
        }

        if ($propertyName === 'editData.creater_type') {
            $this->syncCreaterTypeSideEffects('editData');
        }
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->resetCreateData();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingExerciseId = null;
        $this->resetEditData();
    }

    public function prefillEditExercise(string $payloadJson): void
    {
        $startedAt = microtime(true);
        $stepMs = [];

        /** @var array<string, mixed> $row */
        $row = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
        $stepMs['decode'] = round((microtime(true) - $startedAt) * 1000, 2);

        $this->editingExerciseId = (int) ($row['id'] ?? 0);

        $mapStartedAt = microtime(true);
        $therapistUserIds = array_map(
            static fn (array $therapist): int => (int) $therapist['user_id'],
            $this->adminExerciseCreaterTherapists,
        );

        $this->editData = $this->editDataFromLibraryRow(
            $row,
            auth()->id() !== null ? (int) auth()->id() : null,
            $therapistUserIds,
        );
        $stepMs['mapEditData'] = round((microtime(true) - $mapStartedAt) * 1000, 2);

        $this->resetErrorBag();
        $stepMs['total'] = round((microtime(true) - $startedAt) * 1000, 2);

        $this->logAdminExerciseEditPrefillToBrowser($stepMs, strlen($payloadJson));
    }

    /**
     * @param  array<string, float>  $stepMs
     */
    private function logAdminExerciseEditPrefillToBrowser(array $stepMs, int $payloadBytes): void
    {
        if (! config('app.debug')) {
            return;
        }

        $debugPayload = json_encode([
            'exerciseId' => $this->editingExerciseId,
            'payloadBytes' => $payloadBytes,
            'therapistOptionsCount' => count($this->adminExerciseCreaterTherapists),
            'stepMs' => $stepMs,
        ], JSON_THROW_ON_ERROR);

        $this->js('console.log("[admin-exercise-edit][server]", '.$debugPayload.')');
    }

    public function createExercise(IExerciseRepository $exerciseRepository): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('createExercise', 30, 60)) {
            throw ValidationException::withMessages([
                'rate_limit' => 'Too many exercise create requests. Please wait a moment and try again.',
            ]);
        }

        $this->authorize('create', Exercise::class);

        try {
            $this->validate($this->createOnlyRules());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $payload = $this->prepareAdminExercisePayload($this->createData);

        try {
            $validated = Validator::make(
                $payload,
                array_merge($this->adminExercisePayloadRules(), $this->adminExerciseCreaterRules(false)),
            )->validate();

            if (($validated['creater_type'] ?? '') === 'therapist') {
                $validated['is_default'] = false;
            } elseif (($validated['creater_type'] ?? '') === 'me') {
                $validated['is_default'] = true;
            }

            $createrUserId = match ($validated['creater_type']) {
                'me' => $this->resolveAdminCreaterUserIdForMePayload($validated),
                'therapist' => (int) $validated['creater_therapist_user_id'],
                default => null,
            };
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $dto = new CreateExerciseData(
            name: trim((string) $validated['name']),
            desc: $this->trimmedOrNullAdminPayload($validated['desc'] ?? null),
            instructions: $this->trimmedOrNullAdminPayload($validated['instructions'] ?? null),
            targetMuscle: $this->trimmedOrNullAdminPayload($validated['target_munscle'] ?? null),
            bodyArea: $this->trimmedOrNullAdminPayload($validated['body_area'] ?? null),
            difficultyLevel: $this->trimmedOrNullAdminPayload($validated['difficulety_klevel'] ?? null),
            equipmentNeeded: $this->trimmedOrNullAdminPayload($validated['equipment_needed'] ?? null),
            userId: $createrUserId,
            isActive: (bool) $validated['is_active'],
            isDefault: (bool) $validated['is_default'],
        );

        try {
            app(CreateExerciseAction::class)->execute($dto);
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.')
                ->danger()
                ->send();

            throw $e;
        }

        $this->resetCreateData();
        $this->refreshExerciseLibrary($exerciseRepository);

        Notification::make()
            ->title('Exercise created successfully')
            ->success()
            ->send();

        $this->dispatch('close-add-admin-exercise-modal');
        $this->dispatchLibraryUpdated();
        // Alpine (wire:ignore) owns the card grid — skip remorph to avoid empty ghost cards.
        $this->skipRender();
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditExerciseFromClient(int $exerciseId, array $clientEditData, IExerciseRepository $exerciseRepository): void
    {
        if ($exerciseId <= 0) {
            return;
        }

        $this->editingExerciseId = $exerciseId;
        $this->editData = $clientEditData;

        $this->updateExercise($exerciseRepository);
    }

    public function updateExercise(IExerciseRepository $exerciseRepository): void
    {
        if ($this->editingExerciseId === null || $this->editingExerciseId <= 0) {
            return;
        }

        abort_unless(auth()->user()?->isAdmin(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('updateExercise', 30, 60)) {
            throw ValidationException::withMessages([
                'rate_limit' => 'Too many exercise update requests. Please wait a moment and try again.',
            ]);
        }

        $exercise = Exercise::query()->find($this->editingExerciseId);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-edit-admin-exercise-modal');

            return;
        }

        $this->authorize('update', $exercise);

        try {
            $this->validate($this->editOnlyRules());
            $resolved = $this->validateAdminExerciseUpdatePayload($exercise, $this->editData);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $validated = $resolved['validated'];
        $createrUserId = $resolved['resolved_user_id'];

        $dto = new UpdateExerciseData(
            id: $this->editingExerciseId,
            name: trim((string) $validated['name']),
            desc: $this->trimmedOrNullAdminPayload($validated['desc'] ?? null),
            instructions: $this->trimmedOrNullAdminPayload($validated['instructions'] ?? null),
            targetMuscle: $this->trimmedOrNullAdminPayload($validated['target_munscle'] ?? null),
            bodyArea: $this->trimmedOrNullAdminPayload($validated['body_area'] ?? null),
            difficultyLevel: $this->trimmedOrNullAdminPayload($validated['difficulety_klevel'] ?? null),
            equipmentNeeded: $this->trimmedOrNullAdminPayload($validated['equipment_needed'] ?? null),
            userId: $createrUserId,
            isActive: (bool) $validated['is_active'],
            isDefault: (bool) $validated['is_default'],
        );

        try {
            app(UpdateExerciseAction::class)->execute($dto);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-edit-admin-exercise-modal');

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.')
                ->danger()
                ->send();

            throw $e;
        }

        $this->editingExerciseId = null;
        $this->resetEditData();
        $this->refreshExerciseLibrary($exerciseRepository);

        Notification::make()
            ->title('Exercise updated successfully')
            ->success()
            ->send();

        $this->dispatch('close-edit-admin-exercise-modal');
        $this->dispatchLibraryUpdated();
        $this->skipRender();
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    /**
     * Alpine calls this to load/filter pages without hydrating the full library.
     *
     * @param  array{
     *     page?: int|string,
     *     search?: string,
     *     body_area?: string,
     *     difficulty?: string,
     *     active_filter?: string,
     *     default_filter?: string,
     *     append?: bool|string|int
     * }  $filters
     * @return array{
     *     exercises: list<array<string, mixed>>,
     *     stats: array<string, int>,
     *     meta: array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool},
     *     filterOptions: array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>},
     *     append: bool
     * }
     */
    public function fetchLibraryPage(array $filters, IExerciseRepository $exerciseRepository): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('fetchLibraryPage', 60, 60)) {
            throw ValidationException::withMessages([
                'rate_limit' => 'Too many library requests. Please wait a moment and try again.',
            ]);
        }

        $this->authorize('viewAny', Exercise::class);

        $append = filter_var($filters['append'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $page = max(1, (int) ($filters['page'] ?? 1));

        $query = new ExerciseLibraryQueryData(
            page: $page,
            perPage: self::PER_PAGE,
            search: trim((string) ($filters['search'] ?? '')),
            bodyArea: trim((string) ($filters['body_area'] ?? '')),
            difficulty: trim((string) ($filters['difficulty'] ?? '')),
            activeStatus: $this->normalizeLibraryChoice((string) ($filters['active_filter'] ?? 'all'), ['all', 'active', 'inactive']),
            defaultFilter: $this->normalizeLibraryChoice((string) ($filters['default_filter'] ?? 'all'), ['all', 'default', 'custom']),
        );

        $paginator = $exerciseRepository->paginateForAdminCardList($query);
        $rows = $paginator
            ->getCollection()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise))
            ->values()
            ->all();

        $this->exerciseCardRows = $append
            ? array_values(array_merge($this->exerciseCardRows, $rows))
            : $rows;
        $this->adminExerciseStats = $exerciseRepository->adminLibraryStats();
        $this->libraryMeta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ];

        return [
            'exercises' => $rows,
            'stats' => $this->adminExerciseStats,
            'meta' => $this->libraryMeta,
            'filterOptions' => $this->adminExerciseFilterOptions,
            'append' => $append,
        ];
    }

    private function refreshExerciseLibrary(IExerciseRepository $exerciseRepository): void
    {
        $this->fetchLibraryPage([
            'page' => 1,
            'search' => '',
            'body_area' => '',
            'difficulty' => '',
            'active_filter' => 'all',
            'default_filter' => 'all',
            'append' => false,
        ], $exerciseRepository);
    }

    private function dispatchLibraryUpdated(): void
    {
        $this->dispatch(
            'admin-exercises-library-updated',
            exercises: $this->exerciseCardRows,
            stats: $this->adminExerciseStats,
            filterOptions: $this->adminExerciseFilterOptions,
            meta: $this->libraryMeta,
        );
    }

    /**
     * @param  list<string>  $allowed
     */
    private function normalizeLibraryChoice(string $value, array $allowed): string
    {
        $value = trim($value);

        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }

    /**
     * @param  'createData'|'editData'  $prefix
     */
    private function syncCreaterTypeSideEffects(string $prefix): void
    {
        if ($this->{$prefix}['creater_type'] === 'me') {
            $this->{$prefix}['is_default'] = true;
        } elseif ($this->{$prefix}['creater_type'] === 'therapist') {
            $this->{$prefix}['is_default'] = false;
        }

        if ($this->{$prefix}['creater_type'] !== 'therapist') {
            $this->{$prefix}['creater_therapist_user_id'] = '';
        }

        if ($this->{$prefix}['creater_type'] !== 'other') {
            $this->{$prefix}['creater_other_label'] = '';
        }
    }

    /**
     * @return array<string, array<int, string>>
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
     * @return array<string, array<int, string>>
     */
    private function editOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'editData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function resetCreateData(): void
    {
        $this->createData = $this->defaultAdminExerciseCreateData();
    }

    private function resetEditData(): void
    {
        $this->editData = $this->defaultAdminExerciseCreateData();
        $this->editData['is_default'] = false;
    }
}
