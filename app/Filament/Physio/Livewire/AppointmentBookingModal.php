<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\ManagesAppointmentBooking;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AppointmentBookingModal extends Component
{
    use ManagesAppointmentBooking;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;

    public bool $mobileAppointmentPage = true;

    protected IAppointmentRepository $repository;

    protected IFeatureAccessService $featureAccessService;

    public function boot(IAppointmentRepository $repository, IFeatureAccessService $featureAccessService): void
    {
        $this->repository = $repository;
        $this->featureAccessService = $featureAccessService;
    }

    #[On('open-appointment-booking')]
    public function handleOpenBooking(?string $dateStr = null): void
    {
        if ($dateStr !== null && $dateStr !== '') {
            $this->openSlideoverForDate($dateStr);
        } else {
            $this->openSlideover();
        }
    }

    #[On('open-appointment-edit')]
    public function handleOpenEdit(string $encryptedId): void
    {
        $this->openEdit($encryptedId);
    }

    public function render(): View
    {
        return view('filament.physio.livewire.appointment-booking-modal');
    }
}
