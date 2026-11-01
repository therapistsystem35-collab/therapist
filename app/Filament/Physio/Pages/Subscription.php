<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Models\Subscription as SubscriptionModel;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Services\TherapistUsageService;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Therapists\Support\TherapistUsageTrendBuilder;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class Subscription extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'Subscription';

    protected static ?int $navigationSort = 80;

    protected static string|\UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $slug = 'subscription';

    protected string $view = 'filament.physio.pages.subscription';

    protected SubscriptionPlanPreviewService $previewService;

    protected TherapistSubscriptionAccountService $accountService;

    protected SubscriptionRepository $subscriptionRepository;

    protected TherapistUsageService $usageService;

    protected AdminSettingService $adminSettingService;

    protected SubscriptionRenewalGate $renewalGate;

    protected QuotaLimitRepository $quotaLimitRepository;

    public bool $subscribeThankYouOpen = false;

    /**
     * Client-facing renewal gate. Must be a public Livewire property (not only a computed
     * getter) so Alpine can entangle it — `$wire.subscribeLocked` for a missing/computed
     * name is a method wrapper and is always truthy, which blocked the subscribe modal.
     */
    public bool $subscribeLocked = false;

    /**
     * @var array{planName: string, periodLabel: string, totalLabel: string, endsAtLabel: string}
     */
    public array $subscribeThankYou = [
        'planName' => '',
        'periodLabel' => '',
        'totalLabel' => '',
        'endsAtLabel' => '',
    ];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->isPhysioTherapist()
            && (bool) $user->is_active;
    }

    public function boot(
        SubscriptionPlanPreviewService $previewService,
        TherapistSubscriptionAccountService $accountService,
        SubscriptionRepository $subscriptionRepository,
        TherapistUsageService $usageService,
        AdminSettingService $adminSettingService,
        SubscriptionRenewalGate $renewalGate,
        QuotaLimitRepository $quotaLimitRepository,
    ): void {
        $this->renewalGate = $renewalGate;
        $this->previewService = $previewService;
        $this->accountService = $accountService;
        $this->subscriptionRepository = $subscriptionRepository;
        $this->usageService = $usageService;
        $this->adminSettingService = $adminSettingService;
        $this->quotaLimitRepository = $quotaLimitRepository;
    }

    public function mount(): void
    {
        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('physio-dashboard/subscription')
        ) {
            $this->redirect('/next/physio-dashboard/subscription', navigate: false);

            return;
        }

        $this->refreshSubscribeLock();
    }

    public function getTitle(): string
    {
        return 'Subscription';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array{
     *     periods: list<int>,
     *     plans: list<array<string, mixed>>
     * }
     */
    public function getPreviewPayloadProperty(): array
    {
        return $this->previewService->buildPreviewPayload(
            activeOnly: true,
            excludeZeroPrice: true,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getAccountContextProperty(): array
    {
        $user = Auth::user();

        if ($user === null) {
            return [
                'has_active_subscription' => false,
                'subscription_ends_at' => null,
                'subscription_ends_at_label' => null,
                'days_remaining' => null,
                'can_cancel_subscription' => false,
                'is_cancelled_grace_period' => false,
                'cancellation_grace_ends_at_label' => now()->addDays(7)->format('M j, Y'),
                'current_plan_id' => null,
                'current_plan_name' => null,
                'current_plan' => null,
            ];
        }

        return $this->accountService->buildAccountContext($user);
    }

    /**
     * @return array{
     *     patients: array<string, mixed>,
     *     storage: array<string, mixed>,
     * }
     */
    public function getUsageStatsProperty(): array
    {
        $userId = Auth::id();

        if ($userId === null) {
            return TherapistUsageFormatter::emptySnapshot();
        }

        return $this->usageService->snapshotForTherapist((int) $userId);
    }

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     patients: array{labels: list<string>, values: list<float>, has_data: bool},
     *     storage: array{labels: list<string>, values: list<float>, has_data: bool},
     * }
     */
    public function getUsageTrendsProperty(): array
    {
        $userId = Auth::id();

        if ($userId === null) {
            return TherapistUsageTrendBuilder::emptyTrends(30);
        }

        return $this->usageService->trendsForTherapist((int) $userId, 30);
    }

    /**
     * Read-only patient capacity breakdown for the usage presentation.
     *
     * @return array{base: int|null, extra: int, effective: int|null, label: string}
     */
    public function getPatientCapacityProperty(): array
    {
        $userId = Auth::id();
        $accountContext = $this->accountContext;
        $base = isset($accountContext['current_plan']['max_patients'])
            ? (int) $accountContext['current_plan']['max_patients']
            : null;
        $effective = $this->usageStats['patients']['max'] ?? null;
        $extra = $userId !== null
            ? $this->quotaLimitRepository->sumNumberForTherapist((int) $userId, QuotaLimitType::Patients)
            : 0;

        return [
            'base' => $base,
            'extra' => $extra,
            'effective' => is_numeric($effective) ? (int) $effective : null,
            'label' => TherapistUsageFormatter::formatPatientLimitBreakdown(
                $base,
                TherapistUsageFormatter::isUnlimited($base),
                $extra,
                is_numeric($effective) ? (int) $effective : null,
            ),
        ];
    }

    public function getPlansPurchaseEnabledProperty(): bool
    {
        return $this->adminSettingService->isPlansPurchaseEnabled();
    }

    /**
     * Renewing is closed only while a paid plan is still running — cancelling stays available.
     */
    public function refreshSubscribeLock(): void
    {
        $user = Auth::user();

        $this->subscribeLocked = $user instanceof User
            && $this->renewalGate->isLocked($user);
    }

    public function getSubscribeLockedMessageProperty(): string
    {
        $user = Auth::user();

        return $user instanceof User
            ? $this->renewalGate->lockedMessage($user)
            : '';
    }

    public function cancelSubscription(TherapistSubscriptionCancellationService $action): void
    {
        $user = Auth::user();

        if ($user === null) {
            abort(403);
        }

        $subscription = $this->subscriptionRepository->findLatestCancellablePlanSubscriptionForTherapist((int) $user->id);

        if ($subscription === null) {
            Notification::make()
                ->title('Unable to cancel subscription')
                ->body('No active plan subscription was found.')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('cancel', $subscription);

        try {
            $newEndsAt = $action->cancelForTherapist(new CancelTherapistSubscriptionData((int) $user->id));
        } catch (DomainException $exception) {
            Notification::make()
                ->title('Unable to cancel subscription')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Subscription cancelled')
            ->body('Your access continues until '.$newEndsAt->format('M j, Y').' so you can renew or choose another plan.')
            ->success()
            ->send();

        $this->refreshSubscribeLock();
        $this->dispatch('therapist-subscriptions-changed');
        $this->dispatch('close-cancel-subscription-modal');
    }

    public function confirmSubscribe(int $planId, int $durationMonths, TherapistSelfSubscriptionService $action): void
    {
        $user = Auth::user();

        if ($user === null) {
            abort(403);
        }

        if ($this->renewalGate->isLocked($user)) {
            Notification::make()
                ->title('Renewal not available yet')
                ->body($this->subscribeLockedMessage)
                ->danger()
                ->send();

            $this->dispatch('close-subscribe-modal');

            return;
        }

        $this->authorize('subscribe', SubscriptionModel::class);

        $profile = $user->therapistProfile;

        if ($profile === null) {
            Notification::make()
                ->title('Unable to subscribe')
                ->body('Therapist profile not found.')
                ->danger()
                ->send();

            return;
        }

        $allowedPeriods = SubscriptionPlanPricing::billingPeriodMonths();

        Validator::validate(
            [
                'planId' => $planId,
                'durationMonths' => $durationMonths,
            ],
            [
                'planId' => ['required', 'integer', 'exists:subscription_plans,id'],
                'durationMonths' => ['required', 'integer', 'in:'.implode(',', $allowedPeriods)],
            ],
            [],
            [
                'planId' => 'plan',
                'durationMonths' => 'billing period',
            ],
        );

        try {
            $result = $action->subscribe(new SubscribeTherapistPlanData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $user->id,
                planId: $planId,
                durationMonths: $durationMonths,
            ));
        } catch (DomainException $exception) {
            Notification::make()
                ->title('Unable to complete subscription')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        if ($result->redirectToWhish && filled($result->collectUrl)) {
            $this->redirect($result->collectUrl, navigate: false);

            return;
        }

        $subscription = $result->subscription;
        if ($subscription === null) {
            Notification::make()
                ->title('Unable to complete subscription')
                ->body('Checkout did not return a subscription.')
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Subscription active')
            ->body('Your '.$subscription->plan?->name.' plan is now active.')
            ->success()
            ->send();

        $subscription->loadMissing('plan');
        $profile->refresh();

        $durationMonths = (int) $subscription->duration;
        $periodLabel = $durationMonths === 1 ? '1 month' : $durationMonths.' months';
        $amount = (float) $subscription->total_price;
        $totalLabel = '$'.($amount === floor($amount)
            ? number_format($amount, 0)
            : number_format($amount, 2));

        $this->subscribeThankYou = [
            'planName' => (string) ($subscription->plan?->name ?? 'your plan'),
            'periodLabel' => $periodLabel,
            'totalLabel' => $totalLabel,
            'endsAtLabel' => $profile->subscription_ends_at?->format('M j, Y') ?? '',
        ];
        $this->subscribeThankYouOpen = true;

        $this->refreshSubscribeLock();
        $this->dispatch('therapist-subscriptions-changed');
        $this->dispatch('close-subscribe-modal');
    }

    public function closeSubscribeThankYou(): void
    {
        $this->subscribeThankYouOpen = false;
        $this->subscribeThankYou = [
            'planName' => '',
            'periodLabel' => '',
            'totalLabel' => '',
            'endsAtLabel' => '',
        ];
    }

    public function resetSubscribeModal(): void
    {
        // Pattern A hook — server state will be added when payment flow is implemented.
    }

    public function resetCancelSubscriptionModal(): void
    {
        // Pattern A hook — no server-side modal state required.
    }
}
