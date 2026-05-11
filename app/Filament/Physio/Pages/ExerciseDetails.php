<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Models\Exercise;
use BackedEnum;
use Filament\Pages\Page;

class ExerciseDetails extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'exercises/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.pages.exercise-details';

    public ?int $exerciseId = null;

    public function mount(): void
    {
        $exerciseId = (int) request()->query('exercise', 0);

        if ($exerciseId <= 0) {
            abort(404);
        }

        $exercise = Exercise::query()->find($exerciseId);

        if ($exercise === null) {
            abort(404);
        }

        $this->authorize('view', $exercise);

        $this->exerciseId = $exerciseId;
    }

    public function getTitle(): string
    {
        return 'Exercise details';
    }

    /**
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [
            Exercises::getUrl(panel: 'physio') => 'Exercises',
            null => 'Exercise details',
        ];
    }
}
