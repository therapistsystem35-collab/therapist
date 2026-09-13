<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Filament\Physio\Concerns\ManagesAddPatientModal;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class PhysioPatientModal extends Component
{
    use ManagesAddPatientModal;
    use RequiresActiveTherapistSubscription;

    #[On('open-add-patient')]
    public function handleOpenAddPatient(): void
    {
        $this->resetAddModal();
    }

    public function render(): View
    {
        return view('filament.physio.livewire.physio-patient-modal');
    }
}
