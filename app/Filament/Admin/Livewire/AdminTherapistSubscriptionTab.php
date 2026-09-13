<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionWithOptionalExtraDaysAction;
use App\Domains\Subscriptions\Actions\GrantReferralGiftToTherapistAction;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Filament\Admin\Concerns\ManagesAdminTherapistSubscription;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminTherapistSubscriptionTab extends Component
{
    use ManagesAdminTherapistSubscription;
    use NotifiesWithFilament;

    public ?int $therapistId = null;

    public ?int $therapistUserId = null;

    public string $subscriptionPlan = '';

    public string $subscriptionStatus = '';

    public string $renewalDate = '';

    public string $subscriptionEndsAt = '';

    public string $subscriptionEndsAtHuman = '';

    public ?int $subscriptionDaysRemaining = null;

    public string $subscriptionEndsState = 'none';

    protected DiscountSubscriptionPlanRepository $discountRepository;

    protected AssignPlanSubscriptionWithOptionalExtraDaysAction $assignPlanWithOptionalExtraDaysAction;

    protected TherapistSubscriptionAssignmentService $subscriptionAssignmentService;

    protected GrantReferralGiftToTherapistAction $grantReferralGiftAction;

    protected SubscriptionPlanRepository $planRepository;

    public function boot(
        DiscountSubscriptionPlanRepository $discountRepository,
        AssignPlanSubscriptionWithOptionalExtraDaysAction $assignPlanWithOptionalExtraDaysAction,
        TherapistSubscriptionAssignmentService $subscriptionAssignmentService,
        GrantReferralGiftToTherapistAction $grantReferralGiftAction,
        SubscriptionPlanRepository $planRepository,
    ): void {
        $this->discountRepository = $discountRepository;
        $this->assignPlanWithOptionalExtraDaysAction = $assignPlanWithOptionalExtraDaysAction;
        $this->subscriptionAssignmentService = $subscriptionAssignmentService;
        $this->grantReferralGiftAction = $grantReferralGiftAction;
        $this->planRepository = $planRepository;
    }

    public function mount(int $therapistId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->therapistId = $therapistId;
        $this->loadTherapist($therapistId);
    }

    #[On('therapist-subscription-updated')]
    public function handleSubscriptionUpdated(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->loadTherapist($this->therapistId);
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        $this->validateAdminTherapistSubscriptionRealtime($propertyName);
    }

    public function render(): View
    {
        return view('filament.admin.livewire.admin-therapist-subscription-tab', [
            'plansPayload' => $this->plansPayload,
        ]);
    }

    protected function loadTherapist(int $therapistId): void
    {
        $detail = app(TherapistAdminDetailService::class)->execute($therapistId);

        if ($detail === null) {
            abort(404);
        }

        $this->authorize('view', app(TherapistRepository::class)->findById($therapistId));

        $this->therapistUserId = $detail->therapistUserId;
        $this->subscriptionPlan = $detail->subscriptionPlan;
        $this->subscriptionStatus = $detail->subscriptionStatus;
        $this->renewalDate = $detail->renewalDate;
        $this->subscriptionEndsAt = $detail->subscriptionEndsAt;
        $this->subscriptionEndsAtHuman = $detail->subscriptionEndsAtHuman;
        $this->subscriptionDaysRemaining = $detail->subscriptionDaysRemaining;
        $this->subscriptionEndsState = $detail->subscriptionEndsState;
    }
}
