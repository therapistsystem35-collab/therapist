<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Addons\Actions\CancelTherapistAddonAction;
use App\Domains\Subscriptions\Addons\Actions\PurchaseTherapistAddonAction;
use App\Domains\Subscriptions\Addons\DTO\CancelTherapistAddonData;
use App\Domains\Subscriptions\Addons\DTO\PurchaseTherapistAddonData;
use App\Domains\Subscriptions\Addons\Interface\Repositories\IAddonCatalogRepository;
use App\Domains\Subscriptions\Addons\Interface\Repositories\ITherapistAddonRepository;
use App\Domains\Subscriptions\Actions\CancelTherapistSubscriptionAction;
use App\Domains\Subscriptions\Actions\SubscribeTherapistToPlanAction;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Models\Subscription as SubscriptionModel;
use App\Domains\Subscriptions\Services\ExpiryNoticeService;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Interface\Services\ITherapistUsageService;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Therapists\Support\TherapistUsageTrendBuilder;
use App\Domains\Users\Models\User;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Throwable;

class Subscription extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Subscription';

    protected static ?int $navigationSort = 80;

    protected static ?string $slug = 'subscription';

    protected string $view = 'filament.physio.pages.subscription';

    protected SubscriptionPlanPreviewService $previewService;

    protected ITherapistSubscriptionAccountService $accountService;

    protected ISubscriptionRepository $subscriptionRepository;

    protected IAddonCatalogRepository $addonCatalogRepository;

    protected ITherapistAddonRepository $therapistAddonRepository;

    protected ITherapistUsageService $usageService;

    public bool $subscribeThankYouOpen = false;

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
        ITherapistSubscriptionAccountService $accountService,
        ISubscriptionRepository $subscriptionRepository,
        IAddonCatalogRepository $addonCatalogRepository,
        ITherapistAddonRepository $therapistAddonRepository,
        ITherapistUsageService $usageService,
    ): void {
        $this->previewService = $previewService;
        $this->accountService = $accountService;
        $this->subscriptionRepository = $subscriptionRepository;
        $this->addonCatalogRepository = $addonCatalogRepository;
        $this->therapistAddonRepository = $therapistAddonRepository;
        $this->usageService = $usageService;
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

    public function cancelSubscription(CancelTherapistSubscriptionAction $action): void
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
            $newEndsAt = $action->execute(new CancelTherapistSubscriptionData((int) $user->id));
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

        $this->dispatch('therapist-subscriptions-changed');
        $this->dispatch('close-cancel-subscription-modal');
    }

    public function confirmSubscribe(int $planId, int $durationMonths, SubscribeTherapistToPlanAction $action): void
    {
        $user = Auth::user();

        if ($user === null) {
            abort(403);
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
            $subscription = $action->execute(new SubscribeTherapistPlanData(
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

    /**
     * @return array{
     *     enabled: bool,
     *     is_active: bool,
     *     can_cancel: bool,
     *     auto_renew: bool,
     *     price_formatted: string,
     *     started_at: string|null,
     *     period_ends_at: string|null,
     * }
     */
    public function getAiAssistantAddonProperty(): array
    {
        if (! config('ai-assistant.enabled')) {
            return [
                'enabled' => false,
                'is_active' => false,
                'can_cancel' => false,
                'auto_renew' => false,
                'price_formatted' => '',
                'started_at' => null,
                'period_ends_at' => null,
            ];
        }

        $userId = Auth::id();

        if ($userId === null) {
            return [
                'enabled' => true,
                'is_active' => false,
                'can_cancel' => false,
                'auto_renew' => false,
                'price_formatted' => '',
                'started_at' => null,
                'period_ends_at' => null,
            ];
        }

        $catalog = $this->addonCatalogRepository->findActiveByKey(ExpiryNoticeService::AI_ADDON_KEY);
        $addon = $this->therapistAddonRepository->findActiveForTherapistAndKey(
            (int) $userId,
            ExpiryNoticeService::AI_ADDON_KEY,
        );

        $isActive = $addon !== null;

        return [
            'enabled' => true,
            'is_active' => $isActive,
            'can_cancel' => $isActive
                && $addon !== null
                && $addon->auto_renew
                && $addon->cancelled_at === null,
            'auto_renew' => $addon !== null && (bool) $addon->auto_renew,
            'price_formatted' => PaymentTableRowFormatter::formatMoney((float) ($catalog?->price ?? 0)),
            'started_at' => $addon?->started_at?->format('M j, Y'),
            'period_ends_at' => $addon?->current_period_ends_at?->format('M j, Y'),
        ];
    }

    public function purchaseAiAssistantAddon(PurchaseTherapistAddonAction $action): void
    {
        $userId = Auth::id();
        $profile = Auth::user()?->therapistProfile;

        if ($userId === null || $profile === null) {
            return;
        }

        if ($this->aiAssistantAddon['is_active']) {
            Notification::make()
                ->title('AI Assistant is already active')
                ->warning()
                ->send();

            return;
        }

        try {
            $action->execute(new PurchaseTherapistAddonData(
                therapistUserId: (int) $userId,
                therapistProfileId: (int) $profile->id,
                addonKey: ExpiryNoticeService::AI_ADDON_KEY,
                activatedByUserId: (int) $userId,
                markInitialPaymentPaid: false,
            ));
        } catch (DomainException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();

            return;
        } catch (Throwable $throwable) {
            report($throwable);
            Notification::make()
                ->title('Could not activate AI Assistant')
                ->body('Please try again or contact support.')
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('AI Assistant active')
            ->body('Your AI Assistant add-on is now active.')
            ->success()
            ->send();

        $this->dispatch('ai-assistant-access-changed');
    }

    public function cancelAiAssistantAddon(CancelTherapistAddonAction $action): void
    {
        $userId = Auth::id();

        if ($userId === null) {
            abort(403);
        }

        try {
            $addon = $action->execute(new CancelTherapistAddonData(
                therapistUserId: (int) $userId,
                addonKey: ExpiryNoticeService::AI_ADDON_KEY,
            ));
        } catch (DomainException $exception) {
            Notification::make()
                ->title('Unable to cancel AI Assistant')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('AI Assistant cancelled')
            ->body('Your access continues until '.$addon->current_period_ends_at?->format('M j, Y').'.')
            ->success()
            ->send();
    }
}
