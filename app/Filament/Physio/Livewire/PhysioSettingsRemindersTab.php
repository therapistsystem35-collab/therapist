<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsReminders;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class PhysioSettingsRemindersTab extends Component
{
    use InteractsWithPhysioSettingsSupport;
    use ManagesPhysioSettingsReminders;

    public function boot(FeatureAccessService $featureAccessService): void
    {
        $this->featureAccessService = $featureAccessService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->mountPhysioSettingsReminders();
    }

    public function updated(string $propertyName): void
    {
        $this->handleReminderPropertyUpdated($propertyName);
    }

    public function render(): View
    {
        return view(
            'filament.physio.livewire.physio-settings-reminders-tab',
            $this->getRemindersViewData(),
        );
    }
}
