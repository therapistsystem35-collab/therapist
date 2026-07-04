<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Actions\CancelTherapistSubscriptionAction;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class Subscription extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Subscription';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'subscription';

    protected string $view = 'filament.physio.pages.subscription';

    protected SubscriptionPlanPreviewService $previewService;

    protected ITherapistSubscriptionAccountService $accountService;

    protected ISubscriptionRepository $subscriptionRepository;

    public function boot(
        SubscriptionPlanPreviewService $previewService,
        ITherapistSubscriptionAccountService $accountService,
        ISubscriptionRepository $subscriptionRepository,
    ): void {
        $this->previewService = $previewService;
        $this->accountService = $accountService;
        $this->subscriptionRepository = $subscriptionRepository;
    }

    public function getTitle(): string
    {
        return 'Subscription';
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
                'current_plan' => null,
            ];
        }

        return $this->accountService->buildAccountContext($user);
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

    public function resetSubscribeModal(): void
    {
        // Pattern A hook — server state will be added when payment flow is implemented.
    }

    public function resetCancelSubscriptionModal(): void
    {
        // Pattern A hook — no server-side modal state required.
    }
}
