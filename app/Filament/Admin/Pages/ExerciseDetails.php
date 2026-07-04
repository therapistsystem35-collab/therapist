<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\AdminExerciseSessionUsageRowPresenter;
use App\Domains\Exercises\Presenters\AdminExerciseSessionUsageStatsPresenter;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Filament\Admin\Concerns\HandlesAdminExercisePayload;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class ExerciseDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use HandlesAdminExercisePayload;

    private const SESSION_USAGE_PER_PAGE = 50;

    private const SESSION_USAGE_MAX_PAGES = 100;

    protected static ?string $slug = 'exercise-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.exercise-details';

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = null;

    public int $exerciseId = 0;

    public string $exerciseName = '';

    /**
     * Admin detail-page row produced by {@see ExerciseLibraryRowPresenter::toAdminDetailsArray()}.
     *
     * @var array<string, mixed>
     */
    public array $exercise = [];

    /**
     * @var array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>}
     */
    public array $adminExerciseFilterOptions = [];

    /**
     * @var list<array{user_id: int, label: string}>
     */
    public array $adminExerciseCreaterTherapists = [];

    /** @var array<string, mixed> */
    public array $editData = [];

    public function mount(
        ITherapistUserSelectRepository $therapistUserSelectRepository,
        ?int $exerciseId = null,
    ): void {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->adminExerciseCreaterTherapists = $therapistUserSelectRepository->allTherapistsForAdminSelectOrderedByLabel();

        if ($exerciseId === null || $exerciseId <= 0) {
            $exerciseId = (int) request()->input('exercise_id', 0);
        }

        if ($exerciseId <= 0) {
            abort(404);
        }

        $exercise = Exercise::query()
            ->withCount(['images', 'sessionExercises'])
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
            ])
            ->find($exerciseId);

        if ($exercise === null) {
            abort(404);
        }

        $this->authorize('view', $exercise);

        $this->exerciseId = $exerciseId;
        $this->exerciseName = (string) $exercise->name;
        $this->exercise = ExerciseLibraryRowPresenter::toAdminDetailsArray($exercise);
        $this->adminExerciseFilterOptions = $this->filterOptionsForExercise($this->exercise);
        $this->syncEditDataFromExercise();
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
        $createrEdit = $this->adminExerciseCreaterRules(true);

        $rules = [];

        foreach ($base as $field => $fieldRules) {
            $rules['editData.'.$field] = $fieldRules;
        }

        foreach ($createrEdit as $field => $fieldRules) {
            $rules['editData.'.$field] = $fieldRules;
        }

        return $rules;
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName);
        }

        if ($propertyName === 'editData.creater_type') {
            $this->syncCreaterTypeSideEffects();
        }
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->syncEditDataFromExercise();
    }

    public function updateExercise(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($this->exerciseId);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-edit-exercise-details-modal');

            return;
        }

        $this->authorize('update', $exercise);

        try {
            $this->validate();
            $resolved = $this->validateAdminExerciseUpdatePayload($exercise, $this->editData);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $validated = $resolved['validated'];
        $createrUserId = $resolved['resolved_user_id'];

        $dto = new UpdateExerciseData(
            id: $this->exerciseId,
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

            $this->dispatch('close-edit-exercise-details-modal');

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.')
                ->danger()
                ->send();

            throw $e;
        }

        $this->refreshExerciseDetails();

        Notification::make()
            ->title('Exercise updated successfully')
            ->success()
            ->send();

        $this->dispatch('close-edit-exercise-details-modal');
        $this->dispatch('admin-exercise-details-updated', exercise: $this->exercise);
    }

    public function confirmDeleteExercise(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($this->exerciseId);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-delete-exercise-details-modal');

            return;
        }

        $this->authorize('delete', $exercise);

        try {
            app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: $this->exerciseId));
        } catch (ExerciseCannotBeDeleted $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();

            $this->dispatch('close-delete-exercise-details-modal');

            return;
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-delete-exercise-details-modal');

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.')
                ->danger()
                ->send();

            throw $e;
        }

        Notification::make()
            ->title('Exercise deleted')
            ->success()
            ->send();

        $this->redirect(Exercises::getUrl(panel: 'admin'));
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

    private function syncEditDataFromExercise(): void
    {
        $therapistUserIds = array_map(
            static fn (array $therapist): int => (int) $therapist['user_id'],
            $this->adminExerciseCreaterTherapists,
        );

        $this->editData = $this->editDataFromLibraryRow(
            $this->exercise,
            auth()->id() !== null ? (int) auth()->id() : null,
            $therapistUserIds,
        );
    }

    private function syncCreaterTypeSideEffects(): void
    {
        if ($this->editData['creater_type'] === 'me') {
            $this->editData['is_default'] = true;
        } elseif ($this->editData['creater_type'] === 'therapist') {
            $this->editData['is_default'] = false;
        }

        if ($this->editData['creater_type'] !== 'therapist') {
            $this->editData['creater_therapist_user_id'] = '';
        }

        if ($this->editData['creater_type'] !== 'other') {
            $this->editData['creater_other_label'] = '';
        }
    }

    private function refreshExerciseDetails(): void
    {
        $fresh = Exercise::query()
            ->withCount(['images', 'sessionExercises'])
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
            ])
            ->find($this->exerciseId);

        if ($fresh === null) {
            return;
        }

        $this->exercise = ExerciseLibraryRowPresenter::toAdminDetailsArray($fresh);
        $this->exerciseName = (string) $fresh->name;
        $this->adminExerciseFilterOptions = $this->filterOptionsForExercise($this->exercise);
        $this->syncEditDataFromExercise();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     ok: bool,
     *     rows?: list<array<string, mixed>>,
     *     pagination?: array<string, int|bool>,
     *     stats?: array<string, mixed>,
     *     therapist_filter_options?: list<array{user_id: int, label: string}>,
     *     error?: string,
     * }
     */
    public function loadSessionUsage(int $exerciseId, int $page = 1, array $filters = []): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($exerciseId);

        if ($exercise === null) {
            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        }

        $this->authorize('view', $exercise);

        $page = max(1, min($page, self::SESSION_USAGE_MAX_PAGES));

        $data = $this->buildSessionUsageQueryData($exerciseId, $page, $filters);

        $repository = app(ISessionExerciseRepository::class);
        $paginator = $repository->paginateForExerciseWithSessionContext($data);
        $rawStats = $repository->statsForExerciseWithSessionContext($data);

        $rows = $paginator->getCollection()
            ->map(static fn ($sessionExercise): array => AdminExerciseSessionUsageRowPresenter::toArray($sessionExercise))
            ->values()
            ->all();

        return [
            'ok' => true,
            'rows' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
                'has_more_pages' => $paginator->hasMorePages(),
                'capped' => (bool) ($rawStats['capped'] ?? false),
                'full_total' => (int) ($rawStats['full_total'] ?? $paginator->total()),
            ],
            'stats' => AdminExerciseSessionUsageStatsPresenter::toArray($rawStats),
            'therapist_filter_options' => $repository->therapistFilterOptionsForExercise($exerciseId),
        ];
    }

    public function getTitle(): string
    {
        return $this->exerciseName !== '' ? $this->exerciseName : 'Exercise details';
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
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [
            Exercises::getUrl(panel: 'admin') => 'Exercises',
            null => $this->exerciseName !== '' ? $this->exerciseName : 'Exercise details',
        ];
    }

    /**
     * Keep preset dropdown values, but include the current exercise's custom values
     * so the edit modal can select them instead of falling back to "Not specified".
     *
     * @param  array<string, mixed>  $exercise
     * @return array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>}
     */
    private function filterOptionsForExercise(array $exercise): array
    {
        return [
            'body_areas' => ExerciseBodyAreas::mergeWithExtras(
                ($currentBodyArea = trim((string) ($exercise['body_area'] ?? ''))) !== ''
                    ? [$currentBodyArea]
                    : [],
            ),
            'difficulties' => ExerciseDifficultyLevels::mergeWithExtras(
                ($currentDifficulty = trim((string) ($exercise['difficulety_klevel'] ?? ''))) !== ''
                    ? [$currentDifficulty]
                    : [],
            ),
            'target_muscles' => ExerciseTargetMuscles::mergeWithExtras(
                ($currentTargetMuscle = trim((string) ($exercise['target_munscle'] ?? ''))) !== ''
                    ? [$currentTargetMuscle]
                    : [],
            ),
        ];
    }

    /**
     * @param  list<string>  $preset
     * @return list<string>
     */
    private function mergeCurrentValueWithPreset(array $preset, mixed $currentValue): array
    {
        $current = is_string($currentValue) ? trim($currentValue) : '';

        if ($current === '' || $current === 'Not specified' || in_array($current, $preset, true)) {
            return $preset;
        }

        $merged = $preset;
        $merged[] = $current;
        natcasesort($merged);

        return array_values($merged);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function buildSessionUsageQueryData(int $exerciseId, int $page, array $filters): ListExerciseSessionUsageData
    {
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $patientUserId = $this->positiveIntOrNull($filters['patient_user_id'] ?? null);
        $therapistId = $this->positiveIntOrNull($filters['therapist_id'] ?? null);
        $injuryId = $this->positiveIntOrNull($filters['injury_id'] ?? null);
        $sessionId = $this->positiveIntOrNull($filters['session_id'] ?? null);
        $sessionExerciseId = $this->positiveIntOrNull($filters['session_exercise_id'] ?? null);

        $datePreset = isset($filters['date_preset']) ? trim((string) $filters['date_preset']) : 'all';
        if (! in_array($datePreset, ['all', '7d', '30d', '90d', 'custom'], true)) {
            $datePreset = 'all';
        }

        $dateFrom = isset($filters['date_from']) ? trim((string) $filters['date_from']) : '';
        $dateTo = isset($filters['date_to']) ? trim((string) $filters['date_to']) : '';

        return new ListExerciseSessionUsageData(
            exerciseId: $exerciseId,
            page: $page,
            perPage: self::SESSION_USAGE_PER_PAGE,
            maxPages: self::SESSION_USAGE_MAX_PAGES,
            search: $search !== '' ? $search : null,
            patientUserId: $patientUserId,
            therapistId: $therapistId,
            injuryId: $injuryId,
            sessionId: $sessionId,
            sessionExerciseId: $sessionExerciseId,
            datePreset: $datePreset,
            dateFrom: $dateFrom !== '' ? $dateFrom : null,
            dateTo: $dateTo !== '' ? $dateTo : null,
        );
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
