<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Storage\Services\StorageService;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsProfile;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class PhysioSettingsProfileTab extends Component
{
    use InteractsWithPhysioSettingsSupport;
    use ManagesPhysioSettingsProfile;

    public function boot(
        StorageService $storageService,
        DeviceSessionService $deviceSessionService,
    ): void {
        $this->storageService = $storageService;
        $this->deviceSessionService = $deviceSessionService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->mountPhysioSettingsProfile();
    }

    public function updated(string $propertyName): void
    {
        $this->handleProfilePropertyUpdated($propertyName);
    }

    public function render(): View
    {
        return view(
            'filament.physio.livewire.physio-settings-profile-tab',
            $this->getProfileViewData(),
        );
    }
}
