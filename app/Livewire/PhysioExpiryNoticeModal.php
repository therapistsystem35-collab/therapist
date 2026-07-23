<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Interface\Services\IExpiryNoticeService;
use App\Domains\Subscriptions\Interface\Services\IReferralGiftPopupService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

final class PhysioExpiryNoticeModal extends Component
{
    public bool $open = false;

    public bool $deferOpen = false;

    public bool $showPlanGrace = false;

    public bool $showAiExpiry = false;

    public int $planGraceDaysRemaining = 0;

    public string $subscriptionPath = '';

    public function mount(
        IExpiryNoticeService $noticeService,
        IReferralGiftPopupService $giftPopupService,
    ): void {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $notice = $noticeService->resolveForUser($user);

        if (! $notice instanceof ExpiryNoticeData) {
            return;
        }

        if ($giftPopupService->shouldShowPopup($user)) {
            $this->deferOpen = true;

            return;
        }

        $this->applyNotice($notice);
    }

    #[On('referral-gift-popup-dismissed')]
    public function openDeferredNotice(IExpiryNoticeService $noticeService): void
    {
        if (! $this->deferOpen) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $notice = $noticeService->resolveForUser($user);

        if (! $notice instanceof ExpiryNoticeData) {
            $this->deferOpen = false;

            return;
        }

        $this->deferOpen = false;
        $this->applyNotice($notice);
    }

    public function dismiss(IExpiryNoticeService $noticeService): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            if ($this->showPlanGrace) {
                $noticeService->acknowledgePlanGracePopup($user);
            }

            if ($this->showAiExpiry) {
                $noticeService->acknowledgeAiExpiryPopup($user);
            }
        }

        $this->open = false;
        $this->showPlanGrace = false;
        $this->showAiExpiry = false;
    }

    public function goToSubscription(IExpiryNoticeService $noticeService): void
    {
        $this->dismiss($noticeService);

        $this->redirect($this->subscriptionPath, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.physio-expiry-notice-modal');
    }

    private function applyNotice(ExpiryNoticeData $notice): void
    {
        $this->open = true;
        $this->showPlanGrace = $notice->showPlanGrace;
        $this->showAiExpiry = $notice->showAiExpiry;
        $this->planGraceDaysRemaining = $notice->planGraceDaysRemaining;
        $this->subscriptionPath = $notice->subscriptionPath;
    }
}
