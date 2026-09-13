<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsLocations;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class PhysioSettingsLocationsTab extends Component
{
    use InteractsWithPhysioSettingsSupport;
    use ManagesPhysioSettingsLocations;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->mountPhysioSettingsLocations();
    }

    public function updated(string $propertyName): void
    {
        $this->handleLocationPropertyUpdated($propertyName);
    }

    public function render(): View
    {
        return view(
            'filament.physio.livewire.physio-settings-locations-tab',
            $this->getLocationsViewData(),
        );
    }
}
