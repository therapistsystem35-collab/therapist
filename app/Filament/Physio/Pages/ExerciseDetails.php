<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Presenters\PhysioExerciseSessionUsageRowPresenter;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ExerciseDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use HandlesPhysioExerciseWrite;
    use NotifiesWithFilament;
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'exercises/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.pages.exercise-details';

    public ?int $exerciseId = null;

    /**
     * Row shape from {@see ExerciseLibraryRowPresenter} for the details UI.
     *
     * @var array<string, mixed>
     */
    public array $exercise = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $sessionUsageRows = [];

    /**
     * @var array{
     *   name: string,
     *   desc: string,
     *   instructions: string,
     *   target_munscle: string,
     *   body_area: string,
     *   difficulety_klevel: string,
     *   equipment_needed: string,
     *   is_active: bool
     * }
     */
    public array $editData = [
        'name' => '',
        'desc' => '',
        'instructions' => '',
        'target_munscle' => 'Not specified',
        'body_area' => 'Not specified',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'is_active' => true,
    ];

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

    public function mount(ISessionExerciseRepository $sessionExerciseRepository): void
    {
        $exerciseId = (int) request()->query('exercise', 0);

        if ($exerciseId <= 0) {
            abort(404);
        }

        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $exercise = Exercise::query()
            ->withCount('sessionExercises')
            ->find($exerciseId);

        if ($exercise === null || ! auth()->user()->can('view', $exercise)) {
            abort(404);
        }

        $therapistUserId = (int) auth()->id();

        $this->exerciseId = $exerciseId;
        $this->exercise = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId);
        $this->sessionUsageRows = $sessionExerciseRepository
            ->listForPhysioTherapistExerciseUsage($exerciseId, $therapistUserId)
            ->map(static fn ($sessionExercise): array => PhysioExerciseSessionUsageRowPresenter::toArray($sessionExercise))
            ->values()
            ->all();

        $this->resetEditForm();
    }

    public function getTitle(): string
    {
        $name = isset($this->exercise['name']) ? (string) $this->exercise['name'] : '';

        return $name !== '' ? $name : 'Exercise details';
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
        $name = isset($this->exercise['name']) ? (string) $this->exercise['name'] : '';

        return [
            Exercises::getUrl(panel: 'physio') => 'Exercises',
            null => $name !== '' ? $name : 'Exercise details',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function updateExercise(array $payload): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        return $this->updatePhysioExercise($this->exerciseId, $payload);
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName, $this->editOnlyRules(), $this->messages());
    }

    public function updateExerciseFromForm(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            return;
        }

        $validated = $this->validate($this->editOnlyRules(), $this->messages());
        $result = $this->updatePhysioExercise($this->exerciseId, $validated['editData']);

        if (! ($result['ok'] ?? false)) {
            return;
        }

        if (isset($result['exercise']) && is_array($result['exercise'])) {
            $this->exercise = $result['exercise'];
        }

        $this->resetEditForm();
        $this->dispatch('close-edit-exercise-modal');
    }

    /**
     * @return array{ok: bool, redirect?: string, message?: string, error?: string}
     */
    public function deleteExercise(): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            $this->notifyError('Exercise not found.');

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        return $this->deletePhysioExercise($this->exerciseId);
    }

    public function deleteExerciseAndRedirect(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            $this->notifyError('Exercise not found.');

            return;
        }

        $result = $this->deletePhysioExercise($this->exerciseId);

        if ($result['ok'] ?? false) {
            $this->redirect(Exercises::getUrl(panel: 'physio'));
        }
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editData = [
            'name' => (string) ($this->exercise['name'] ?? ''),
            'desc' => (string) ($this->exercise['desc'] ?? ''),
            'instructions' => (string) ($this->exercise['instructions'] ?? ''),
            'target_munscle' => (string) ($this->exercise['target_munscle'] ?? 'Not specified'),
            'body_area' => (string) ($this->exercise['body_area'] ?? 'Not specified'),
            'difficulety_klevel' => (string) ($this->exercise['difficulety_klevel'] ?? 'Not specified'),
            'equipment_needed' => (string) ($this->exercise['equipment_needed'] ?? ''),
            'is_active' => (bool) ($this->exercise['is_active'] ?? true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [];
        foreach ($this->exercisePayloadRules() as $key => $ruleSet) {
            $rules['editData.'.$key] = $ruleSet;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'editData.name.required' => 'Exercise name is required.',
            'editData.name.max' => 'Exercise name must be at most 255 characters.',
            'editData.desc.max' => 'Description must be at most 5000 characters.',
            'editData.instructions.max' => 'Instructions are too long.',
            'editData.target_munscle.required' => 'Please choose a target muscle.',
            'editData.target_munscle.in' => 'Invalid target muscle.',
            'editData.body_area.required' => 'Please choose a body area.',
            'editData.body_area.in' => 'Invalid body area.',
            'editData.difficulety_klevel.required' => 'Please choose a difficulty level.',
            'editData.difficulety_klevel.in' => 'Invalid difficulty level.',
            'editData.equipment_needed.max' => 'Equipment field must be at most 255 characters.',
            'editData.is_active.required' => 'Please choose exercise status.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'editData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
