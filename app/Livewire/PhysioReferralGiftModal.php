<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class PhysioReferralGiftModal extends Component
{
    public bool $open = false;

    public function mount(TherapistSubscriptionPopupService $popupService): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        if ($popupService->shouldShowReferralGift($user)) {
            $this->open = true;
        }
    }

    public function dismiss(TherapistSubscriptionPopupService $popupService): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $popupService->acknowledgeReferralGift($user);
        }

        $this->open = false;
        $this->dispatch('referral-gift-popup-dismissed');
    }

    public function render(): View
    {
        return view('livewire.physio-referral-gift-modal');
    }
}
