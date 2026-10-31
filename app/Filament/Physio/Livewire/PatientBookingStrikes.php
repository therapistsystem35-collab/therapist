<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Online booking no-shows for one patient, on the patient profile (spec 14.4). Shown only
 * when the feature is on and the patient has a phone online booking can read. A number at the strike
 * limit cannot submit a request, so this is where a therapist sees and resets it.
 *
 * Only this therapist's strikes are read or changed.
 */
final class PatientBookingStrikes extends Component
{
    use NotifiesWithFilament;

    /** Set once on mount from a patient of this therapist. Locked, so the browser cannot point it at another file. */
    #[Locked]
    public int $patientId = 0;

    public function mount(int $patientId): void
    {
        abort_unless((bool) config('booking.enabled'), 404);
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->patientId = $patientId;
        abort_unless(app(BookingPhoneService::class)->isTherapistPatient((int) auth()->id(), $patientId), 404);
    }

    public function resetStrikes(): void
    {
        if ($this->phoneHash() === null) {
            return;
        }

        // The Action works the phone out again under the lock, from this therapist's patient only.
        $removed = app(ResetStrikesAction::class)->execute(patientId: $this->patientId);

        $removed > 0
            ? $this->notifySuccess('No-shows reset. This number can book online again.')
            : $this->notifyWarning('This patient has no no-shows.');
    }

    public function render(): View
    {
        $hash = $this->phoneHash();
        $therapistId = (int) auth()->id();

        return view('filament.physio.livewire.patient-booking-strikes', [
            'available' => $hash !== null,
            'strikes' => $hash !== null ? app(IStrikeRepository::class)->countFor($therapistId, $hash) : 0,
        ]);
    }

    /**
     * The patient's own phone as the booking domain keys it, or null when they have none online booking can read.
     */
    private function phoneHash(): ?string
    {
        return app(BookingPhoneService::class)->patientPhoneHash((int) auth()->id(), $this->patientId);
    }
}
