<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Subscriptions\Interface\Services\IReferralGiftPopupService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class PhysioReferralGiftModal extends Component
{
    public bool $open = false;

    public function mount(IReferralGiftPopupService $giftPopupService): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        if ($giftPopupService->shouldShowPopup($user)) {
            $this->open = true;
        }
    }

    public function dismiss(IReferralGiftPopupService $giftPopupService): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $giftPopupService->acknowledgePopup($user);
        }

        $this->open = false;
        $this->dispatch('referral-gift-popup-dismissed');
    }

    public function render(): View
    {
        return view('livewire.physio-referral-gift-modal');
    }
}
