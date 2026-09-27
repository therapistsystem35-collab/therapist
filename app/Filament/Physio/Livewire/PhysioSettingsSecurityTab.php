<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsSecurity;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class PhysioSettingsSecurityTab extends Component
{
    use InteractsWithPhysioSettingsSupport;
    use ManagesPhysioSettingsSecurity;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->mountPhysioSettingsSecurity();
    }

    public function updated(string $propertyName): void
    {
        $this->handleSecurityPropertyUpdated($propertyName);
    }

    public function render(): View
    {
        return view('filament.physio.livewire.physio-settings-security-tab');
    }
}
