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
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Filament\Admin\Concerns\HandlesAdminExercisePayload;
use BackedEnum;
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

        $this->exerciseCardRows = $exerciseRepository
            ->allForAdminCardListOrderedByName()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise))
            ->values()
            ->all();

        $this->adminExerciseStats = $exerciseRepository->adminLibraryStats();
        $this->adminExerciseFilterOptions = $this->filterOptionsFromRows($this->exerciseCardRows);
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
     * @param  array<string, mixed>  $payload
     * @return array{
     *     ok: bool,
     *     exercises?: list<array<string, mixed>>,
     *     stats?: array{
     *         total: int,
     *         active: int,
     *         inactive: int,
     *         default_library: int,
     *         with_images: int,
     *     },
     *     filterOptions?: array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>},
     *     error?: string,
     * }
     */
    public function createExercise(array $payload, IExerciseRepository $exerciseRepository): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->authorize('create', Exercise::class);

        $payload = $this->prepareAdminExercisePayload($payload);

        try {
            $validated = Validator::make(
                $payload,
                array_merge($this->adminExercisePayloadRules(), $this->adminExerciseCreaterRules(false)),
            )->validate();

            if (($validated['creater_type'] ?? '') === 'therapist') {
                $validated['is_default'] = false;
            }

            $createrUserId = match ($validated['creater_type']) {
                'me' => $this->resolveAdminCreaterUserIdForMePayload($validated),
                'therapist' => (int) $validated['creater_therapist_user_id'],
                default => null,
            };
        } catch (ValidationException $exception) {
            $first = collect($exception->errors())->flatten()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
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

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            return ['ok' => false, 'error' => $body];
        }

        $fresh = $this->buildAdminLibraryClientPayload($exerciseRepository);

        return [
            'ok' => true,
            'exercises' => $fresh['exercises'],
            'stats' => $fresh['stats'],
            'filterOptions' => $fresh['filterOptions'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     ok: bool,
     *     exercises?: list<array<string, mixed>>,
     *     stats?: array{
     *         total: int,
     *         active: int,
     *         inactive: int,
     *         default_library: int,
     *         with_images: int,
     *     },
     *     filterOptions?: array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>},
     *     error?: string,
     * }
     */
    public function updateExercise(int $id, array $payload, IExerciseRepository $exerciseRepository): array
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

        $fresh = $this->buildAdminLibraryClientPayload($exerciseRepository);

        return [
            'ok' => true,
            'exercises' => $fresh['exercises'],
            'stats' => $fresh['stats'],
            'filterOptions' => $fresh['filterOptions'],
        ];
    }

    /**
     * @return array{
     *     exercises: list<array<string, mixed>>,
     *     stats: array{
     *         total: int,
     *         active: int,
     *         inactive: int,
     *         default_library: int,
     *         with_images: int,
     *     },
     *     filterOptions: array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>},
     * }
     */
    private function buildAdminLibraryClientPayload(IExerciseRepository $exerciseRepository): array
    {
        $rows = $exerciseRepository
            ->allForAdminCardListOrderedByName()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise))
            ->values()
            ->all();

        return [
            'exercises' => $rows,
            'stats' => $exerciseRepository->adminLibraryStats(),
            'filterOptions' => $this->filterOptionsFromRows($rows),
        ];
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
            'body_areas' => $this->mergeDistinctSortedPreservingPresetOrder(self::PRESET_BODY_AREAS, array_keys($areasFromDb)),
            'difficulties' => $this->mergeDistinctSortedPreservingPresetOrder(self::PRESET_DIFFICULTIES, array_keys($difficultiesFromDb)),
            'target_muscles' => $this->mergeDistinctSortedPreservingPresetOrder(self::PRESET_TARGET_MUSCLES, array_keys($musclesFromDb)),
        ];
    }

    /**
     * Preset entries first (in preset order), then remaining values natcasesorted.
     *
     * @param  list<string>  $preset
     * @param  list<string>  $fromDb
     * @return list<string>
     */
    private function mergeDistinctSortedPreservingPresetOrder(array $preset, array $fromDb): array
    {
        $presetSeen = [];
        foreach ($preset as $p) {
            $t = trim($p);
            if ($t !== '') {
                $presetSeen[$t] = true;
            }
        }

        $extras = [];
        foreach ($fromDb as $d) {
            $t = trim((string) $d);
            if ($t === '' || isset($presetSeen[$t])) {
                continue;
            }
            $extras[$t] = true;
        }

        $extraKeys = array_keys($extras);
        natcasesort($extraKeys);

        $result = [];
        foreach ($preset as $p) {
            $t = trim($p);
            if ($t !== '') {
                $result[] = $t;
            }
        }
        foreach ($extraKeys as $k) {
            $result[] = $k;
        }

        return $result;
    }
}
