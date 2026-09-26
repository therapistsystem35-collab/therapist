<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Therapists\Actions\UpdateTherapistPanelThemeAction;
use App\Domains\Therapists\Services\TherapistUiPreferenceService;
use App\Domains\Users\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

final class PhysioThemeSelector extends Component
{
    public string $currentTheme = 'colored';

    protected TherapistUiPreferenceService $therapistUiPreferenceService;

    public function boot(TherapistUiPreferenceService $therapistUiPreferenceService): void
    {
        $this->therapistUiPreferenceService = $therapistUiPreferenceService;
    }

    public function mount(): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        // Panel hooks can leak across Filament panels in long-lived Browser
        // processes; never 403 the host page for non-physio actors.
        if (! $user?->isPhysioTherapist()) {
            $this->skipRender();

            return;
        }

        $this->currentTheme = $this->normalizeTheme($user?->therapistProfile?->panel_theme);
    }

    public function setTheme(string $theme): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user?->isPhysioTherapist(), 403);

        $requestedTheme = strtolower(trim($theme));

        if ($this->currentTheme === $requestedTheme) {
            return;
        }

        try {
            $profile = $this->therapistUiPreferenceService->updatePanelTheme((int) $user->id, $requestedTheme);
            $this->currentTheme = $this->normalizeTheme($profile->panel_theme);
        } catch (Throwable $e) {
            Log::error('Physio panel theme save failed', ['exception' => $e]);

            $this->currentTheme = $this->normalizeTheme($user->therapistProfile?->fresh()?->panel_theme);

            Notification::make()
                ->title('Theme save failed')
                ->body('Something went wrong while saving your theme. Please try again.')
                ->danger()
                ->send();

            $this->dispatch('physio-theme-save-failed', theme: $this->currentTheme);
        }
    }

    public function render(): View
    {
        return view('livewire.physio-theme-selector', [
            'themes' => UpdateTherapistPanelThemeAction::ALLOWED_THEMES,
        ]);
    }

    private function normalizeTheme(?string $theme): string
    {
        $normalized = strtolower(trim((string) $theme));

        return in_array($normalized, UpdateTherapistPanelThemeAction::ALLOWED_THEMES, true)
            ? $normalized
            : 'colored';
    }
}
