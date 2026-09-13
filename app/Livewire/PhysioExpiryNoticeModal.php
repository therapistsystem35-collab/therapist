<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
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

    public int $planGraceDaysRemaining = 0;

    public string $subscriptionPath = '';

    public function mount(TherapistSubscriptionPopupService $popupService): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $notice = $popupService->resolveExpiryNotice($user);

        if (! $notice instanceof ExpiryNoticeData) {
            return;
        }

        if ($popupService->shouldShowReferralGift($user)) {
            $this->deferOpen = true;

            return;
        }

        $this->applyNotice($notice);
    }

    #[On('referral-gift-popup-dismissed')]
    public function openDeferredNotice(TherapistSubscriptionPopupService $popupService): void
    {
        if (! $this->deferOpen) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $notice = $popupService->resolveExpiryNotice($user);

        if (! $notice instanceof ExpiryNoticeData) {
            $this->deferOpen = false;

            return;
        }

        $this->deferOpen = false;
        $this->applyNotice($notice);
    }

    public function dismiss(TherapistSubscriptionPopupService $popupService): void
    {
        $user = Auth::user();

        if ($user instanceof User && $this->showPlanGrace) {
            $popupService->acknowledgePlanGracePopup($user);
        }

        $this->open = false;
        $this->showPlanGrace = false;
        $this->dispatch('expiry-notice-popup-dismissed');
    }

    public function goToSubscription(TherapistSubscriptionPopupService $popupService): void
    {
        $this->dismiss($popupService);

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
        $this->planGraceDaysRemaining = $notice->planGraceDaysRemaining;
        $this->subscriptionPath = $notice->subscriptionPath;
    }
}
