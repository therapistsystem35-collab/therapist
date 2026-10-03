<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Booking\Actions\BlockPhoneAction;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Patients\Models\Patient;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Online booking no-shows and blocking for one patient, on the patient profile (spec 14.4). Shown only
 * when the feature is on and the patient has a phone online booking can read. A number at the strike
 * limit cannot submit a request, so this is where a therapist sees and resets it.
 *
 * Only this therapist's strikes and blocks are read or changed.
 */
final class PatientBookingStrikes extends Component
{
    use NotifiesWithFilament;

    public int $patientId = 0;

    public string $blockNote = '';

    public bool $blocking = false;

    public function mount(int $patientId): void
    {
        abort_unless((bool) config('booking.enabled'), 404);
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->patientId = $patientId;
        abort_unless($this->patient() !== null, 404);
    }

    public function resetStrikes(): void
    {
        $hash = $this->phoneHash();

        if ($hash === null) {
            return;
        }

        $removed = app(ResetStrikesAction::class)->execute($hash);

        $removed > 0
            ? $this->notifySuccess('No-shows reset. This number can book online again.')
            : $this->notifyWarning('This patient has no no-shows.');
    }

    public function startBlock(): void
    {
        $this->resetErrorBag();
        $this->blockNote = '';
        $this->blocking = true;
    }

    public function cancelBlock(): void
    {
        $this->blocking = false;
    }

    public function confirmBlock(): void
    {
        $hash = $this->phoneHash();

        if ($hash === null) {
            return;
        }

        try {
            app(BlockPhoneAction::class)->executeForHash($hash, $this->blockNote);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, (string) $messages[0]);
            }

            return;
        }

        $this->blocking = false;
        $this->notifySuccess('Number blocked from online booking.');
    }

    public function render(): View
    {
        $hash = $this->phoneHash();
        $therapistId = (int) auth()->id();

        return view('filament.physio.livewire.patient-booking-strikes', [
            'available' => $hash !== null,
            'strikes' => $hash !== null ? app(IStrikeRepository::class)->countFor($therapistId, $hash) : 0,
            'blocked' => $hash !== null && app(IBlocklistRepository::class)->isBlocked($therapistId, $hash),
        ]);
    }

    private function patient(): ?Patient
    {
        return Patient::query()
            ->with('user')
            ->where('therapist_id', (int) auth()->id())
            ->find($this->patientId);
    }

    /**
     * The patient's own phone as the booking domain keys it, or null when they have none online booking can read.
     */
    private function phoneHash(): ?string
    {
        $phone = trim((string) $this->patient()?->user?->phone);

        if ($phone === '') {
            return null;
        }

        try {
            return app(BookingPhoneService::class)->parse($phone)->hash;
        } catch (InvalidBookingPhoneException) {
            return null;
        }
    }
}
