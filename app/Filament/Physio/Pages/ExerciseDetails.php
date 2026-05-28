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
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ExerciseDetails extends Page
{
    use HandlesPhysioExerciseWrite;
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

    /**
     * @return array{ok: bool, redirect?: string, message?: string, error?: string}
     */
    public function deleteExercise(): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        return $this->deletePhysioExercise($this->exerciseId);
    }

    public function resetEditForm(): void
    {
        // Alpine draft owns form state on this page.
    }
}
