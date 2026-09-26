<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Exercises\Actions\SetDefaultLibraryModeAction;
use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings: "Use the default exercise library" (therapist_profiles.default_library_enabled).
 * Off hides every default exercise except ones explicitly activated; per-exercise
 * choices are kept across switching it off and on.
 */
final class PhysioSettingsExerciseLibraryTab extends Component
{
    use NotifiesWithFilament;

    public bool $defaultLibraryEnabled = true;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->defaultLibraryEnabled = app(IExerciseVisibilityService::class)
            ->isDefaultLibraryEnabled((int) auth()->id());
    }

    public function updatedDefaultLibraryEnabled(mixed $value): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $therapistUserId = (int) auth()->id();
        $enabled = (bool) $value;

        if (! ExerciseRateLimiter::attemptLivewire('setDefaultLibraryMode', 20, 60)) {
            $this->defaultLibraryEnabled = ! $enabled;
            $this->notifyError('Too many requests. Please wait a moment and try again.');

            return;
        }

        app(SetDefaultLibraryModeAction::class)->execute(new SetDefaultLibraryModeData($therapistUserId, $enabled));

        $this->defaultLibraryEnabled = app(IExerciseVisibilityService::class)->isDefaultLibraryEnabled($therapistUserId);
        $this->notifySuccess($this->defaultLibraryEnabled
            ? 'Default exercise library turned on.'
            : 'Default exercise library turned off.');
    }

    public function render(): View
    {
        return view('filament.physio.livewire.physio-settings-exercise-library-tab');
    }
}
