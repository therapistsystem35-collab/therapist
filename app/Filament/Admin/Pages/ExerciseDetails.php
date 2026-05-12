<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Exercises\Models\Exercise;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class ExerciseDetails extends Page
{
    protected static ?string $slug = 'exercise-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.exercise-details';

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = null;

    public int $exerciseId = 0;

    public string $exerciseName = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exerciseId = (int) request()->query('exercise_id', 0);

        if ($exerciseId <= 0) {
            abort(404);
        }

        $exercise = Exercise::query()->find($exerciseId);

        if ($exercise === null) {
            abort(404);
        }

        $this->authorize('view', $exercise);

        $this->exerciseId = $exerciseId;
        $this->exerciseName = (string) $exercise->name;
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
}
