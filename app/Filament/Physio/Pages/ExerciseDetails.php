<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ExerciseDetails extends Page
{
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

    public function mount(): void
    {
        $exerciseId = (int) request()->query('exercise', 0);

        if ($exerciseId <= 0) {
            abort(404);
        }

        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $exercise = Exercise::query()->find($exerciseId);

        if ($exercise === null || ! auth()->user()->can('view', $exercise)) {
            abort(404);
        }

        $this->exerciseId = $exerciseId;
        $this->exercise = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) auth()->id());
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
}
