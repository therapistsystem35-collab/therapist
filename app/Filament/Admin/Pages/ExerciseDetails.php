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
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Filament\Admin\Concerns\HandlesAdminExercisePayload;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class ExerciseDetails extends Page
{
    use HandlesAdminExercisePayload;

    private const SESSION_USAGE_PER_PAGE = 50;

    private const SESSION_USAGE_MAX_PAGES = 100;

    /** @var list<string> */
    private const PRESET_BODY_AREAS = ['Ankle', 'Back', 'Core', 'Hip', 'Knee', 'Shoulder'];

    /** @var list<string> */
    private const PRESET_DIFFICULTIES = ['Beginner', 'Intermediate', 'Advanced'];

    /** @var list<string> */
    private const PRESET_TARGET_MUSCLES = [
        'Abdominals',
        'Adductors',
        'Biceps',
        'Calves',
        'Chest',
        'Deltoids',
        'Forearms',
        'Glutes',
        'Hamstrings',
        'Hip flexors',
        'Latissimus dorsi',
        'Lower back',
        'Neck',
        'Obliques',
        'Quadriceps',
        'Rotator cuff',
        'Trapezius',
        'Triceps',
        'Upper back',
        'Wrist flexors',
    ];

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

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     ok: bool,
     *     exercise?: array<string, mixed>,
     *     error?: string,
     * }
     */
    public function updateExercise(int $id, array $payload): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($id);

        if ($exercise === null) {
            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        }

        $this->authorize('update', $exercise);

        try {
            $resolved = $this->validateAdminExerciseUpdatePayload($exercise, $payload);
        } catch (ValidationException $exception) {
            $first = collect($exception->errors())->flatten()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
        }

        $validated = $resolved['validated'];
        $createrUserId = $resolved['resolved_user_id'];

        $dto = new UpdateExerciseData(
            id: $id,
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
            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        } catch (Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            return ['ok' => false, 'error' => $body];
        }

        $fresh = Exercise::query()
            ->withCount(['images', 'sessionExercises'])
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
            ])
            ->find($id);

        if ($fresh === null) {
            return ['ok' => false, 'error' => 'Exercise not found after update.'];
        }

        $this->exercise = ExerciseLibraryRowPresenter::toAdminDetailsArray($fresh);
        $this->exerciseName = (string) $fresh->name;

        return [
            'ok' => true,
            'exercise' => $this->exercise,
        ];
    }

    /**
     * @return array{ok: bool, redirect?: string, error?: string}
     */
    public function deleteExercise(int $id): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($id);

        if ($exercise === null) {
            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        }

        $this->authorize('delete', $exercise);

        try {
            app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: $id));
        } catch (ExerciseCannotBeDeleted $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (ModelNotFoundException) {
            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        } catch (Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            return ['ok' => false, 'error' => $body];
        }

        return [
            'ok' => true,
            'redirect' => Exercises::getUrl(panel: 'admin'),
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
            'body_areas' => $this->mergeCurrentValueWithPreset(self::PRESET_BODY_AREAS, $exercise['body_area'] ?? null),
            'difficulties' => $this->mergeCurrentValueWithPreset(self::PRESET_DIFFICULTIES, $exercise['difficulety_klevel'] ?? null),
            'target_muscles' => $this->mergeCurrentValueWithPreset(self::PRESET_TARGET_MUSCLES, $exercise['target_munscle'] ?? null),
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
