<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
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

    /**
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
     * @var list<array{user_id: int, label: string}>
     */
    public array $adminExerciseCreaterTherapists = [];

    /** @var array<string, mixed> */
    public array $createData = [];

    public ?int $editingExerciseId = null;

    /** @var array<string, mixed> */
    public array $editData = [];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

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

    private function refreshExerciseLibrary(IExerciseRepository $exerciseRepository): void
    {
        $this->exerciseCardRows = $exerciseRepository
            ->allForAdminCardListOrderedByName()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise))
            ->values()
            ->all();

        $this->adminExerciseStats = $exerciseRepository->adminLibraryStats();
        $this->adminExerciseFilterOptions = $this->filterOptionsFromRows($this->exerciseCardRows);
    }

    private function dispatchLibraryUpdated(): void
    {
        $this->dispatch(
            'admin-exercises-library-updated',
            exercises: $this->exerciseCardRows,
            stats: $this->adminExerciseStats,
            filterOptions: $this->adminExerciseFilterOptions,
        );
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

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>}
     */
    private function filterOptionsFromRows(array $rows): array
    {
        $areasFromDb = [];
        $difficultiesFromDb = [];
        $musclesFromDb = [];

        foreach ($rows as $row) {
            $area = trim((string) ($row['body_area'] ?? ''));
            if ($area !== '') {
                $areasFromDb[$area] = true;
            }

            $level = trim((string) ($row['difficulety_klevel'] ?? ''));
            if ($level !== '') {
                $difficultiesFromDb[$level] = true;
            }

            $muscle = trim((string) ($row['target_munscle'] ?? ''));
            if ($muscle !== '') {
                $musclesFromDb[$muscle] = true;
            }
        }

        return [
            'body_areas' => ExerciseBodyAreas::mergeWithExtras(array_keys($areasFromDb)),
            'difficulties' => ExerciseDifficultyLevels::mergeWithExtras(array_keys($difficultiesFromDb)),
            'target_muscles' => ExerciseTargetMuscles::mergeWithExtras(array_keys($musclesFromDb)),
        ];
    }
}
