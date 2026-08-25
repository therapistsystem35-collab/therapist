<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

final class PatientThemeSelector extends Component
{
    /** @var list<string> */
    public const array ALLOWED_THEMES = ['colored', 'white', 'dark'];

    public string $currentTheme = 'colored';

    public function mount(): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user?->isPatient(), 403);

        $this->currentTheme = $this->normalizeTheme($user->patient?->panel_theme);
    }

    public function setTheme(string $theme): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user?->isPatient(), 403);

        $requestedTheme = $this->normalizeTheme($theme);

        if ($this->currentTheme === $requestedTheme) {
            return;
        }

        try {
            /** @var Patient|null $patient */
            $patient = $user->patient()->first();

            if ($patient === null) {
                return;
            }

            $patient->forceFill([
                'panel_theme' => $requestedTheme,
            ])->save();

            $this->currentTheme = $requestedTheme;
        } catch (Throwable $e) {
            Log::error('Patient panel theme save failed', ['exception' => $e]);

            $this->currentTheme = $this->normalizeTheme($user->patient?->fresh()?->panel_theme);

            Notification::make()
                ->title('Theme save failed')
                ->body('Something went wrong while saving your theme. Please try again.')
                ->danger()
                ->send();

            $this->dispatch('patient-theme-save-failed', theme: $this->currentTheme);
        }
    }

    public function render(): View
    {
        return view('livewire.patient-theme-selector', [
            'themes' => self::ALLOWED_THEMES,
        ]);
    }

    private function normalizeTheme(?string $theme): string
    {
        $normalized = strtolower(trim((string) $theme));

        return in_array($normalized, self::ALLOWED_THEMES, true) ? $normalized : 'colored';
    }
}
