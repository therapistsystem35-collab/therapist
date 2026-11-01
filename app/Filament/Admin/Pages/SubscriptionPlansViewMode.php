<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Http\Controllers\Spa\SpaController;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class SubscriptionPlansViewMode extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;

    protected static ?string $slug = 'subscription-plans/view-mode';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.subscription-plans-view-mode';

    protected static ?string $title = 'View mode';

    protected SubscriptionPlanPreviewService $previewService;

    public function boot(SubscriptionPlanPreviewService $previewService): void
    {
        $this->previewService = $previewService;
    }

    public function mount(): void
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/subscription-plans/view-mode', navigate: false);
        }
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
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [
            SubscriptionPlans::getUrl(panel: 'admin') => 'Subscription Plans',
            null => 'View mode',
        ];
    }

    /**
     * @return array{
     *     periods: list<int>,
     *     plans: list<array<string, mixed>>
     * }
     */
    public function getPreviewPayloadProperty(): array
    {
        return $this->previewService->buildPreviewPayload(activeOnly: true);
    }
}
