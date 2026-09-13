<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Livewire\Concerns\ManagesAppointmentBooking;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AppointmentBookingModal extends Component
{
    use ManagesAppointmentBooking;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;

    public bool $mobileAppointmentPage = true;

    protected AppointmentRepository $repository;

    protected FeatureAccessService $featureAccessService;

    public function boot(AppointmentRepository $repository, FeatureAccessService $featureAccessService): void
    {
        $this->repository = $repository;
        $this->featureAccessService = $featureAccessService;
    }

    #[On('open-appointment-booking')]
    public function handleOpenBooking(
        ?string $dateStr = null,
        ?int $patientId = null,
        ?string $patientName = null,
    ): void {
        if ($dateStr !== null && $dateStr !== '') {
            $this->openSlideoverForDate($dateStr);
        } else {
            $this->openSlideover();
        }

        if ($patientId !== null && $patientId > 0 && is_string($patientName) && $patientName !== '') {
            $this->selectPatient($patientId, $patientName);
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
