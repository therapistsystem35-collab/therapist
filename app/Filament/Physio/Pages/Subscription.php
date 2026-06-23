<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use BackedEnum;
use Filament\Pages\Page;

class Subscription extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Subscription';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'subscription';

    protected string $view = 'filament.physio.pages.subscription';

    protected SubscriptionPlanPreviewService $previewService;

    public function boot(SubscriptionPlanPreviewService $previewService): void
    {
        $this->previewService = $previewService;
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
}
