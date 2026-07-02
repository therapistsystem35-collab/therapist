<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use BackedEnum;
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

    public function boot(
        SubscriptionPlanPreviewService $previewService,
        ITherapistSubscriptionAccountService $accountService,
    ): void {
        $this->previewService = $previewService;
        $this->accountService = $accountService;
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
     * @return array{
     *     has_active_subscription: bool,
     *     subscription_ends_at: string|null,
     *     subscription_ends_at_label: string|null,
     *     days_remaining: int|null,
     *     current_plan: array<string, mixed>|null,
     * }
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
                'current_plan' => null,
            ];
        }

        return $this->accountService->buildAccountContext($user);
    }

    public function resetSubscribeModal(): void
    {
        // Pattern A hook — server state will be added when payment flow is implemented.
    }
}
