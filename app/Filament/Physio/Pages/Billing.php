<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Interface\Services\ITherapistBillingService;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use App\Domains\Therapists\Interface\Services\ITherapistUsageService;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Therapists\Support\TherapistUsageTrendBuilder;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class Billing extends Page
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'Billing & Usage';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'billing';

    protected string $view = 'filament.physio.pages.billing';

    protected ITherapistBillingService $billingService;

    protected ITherapistUsageService $usageService;

    public function boot(
        ITherapistBillingService $billingService,
        ITherapistUsageService $usageService,
    ): void {
        $this->billingService = $billingService;
        $this->usageService = $usageService;
    }

    public function getTitle(): string
    {
        return 'Billing & Usage';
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
     * @return array{
     *     total_paid: float,
     *     total_paid_formatted: string,
     *     paid_count: int,
     *     failed_count: int,
     *     outstanding_count: int,
     * }
     */
    public function getBillingStatsProperty(): array
    {
        $userId = Auth::id();

        if ($userId === null) {
            return [
                'total_paid' => 0.0,
                'total_paid_formatted' => PaymentTableRowFormatter::formatMoney(0),
                'paid_count' => 0,
                'failed_count' => 0,
                'outstanding_count' => 0,
            ];
        }

        $stats = $this->billingService->statsForTherapist((int) $userId);

        return [
            'total_paid' => $stats['total_paid'],
            'total_paid_formatted' => PaymentTableRowFormatter::formatMoney($stats['total_paid']),
            'paid_count' => $stats['paid_count'],
            'failed_count' => $stats['failed_count'],
            'outstanding_count' => $stats['outstanding_count'],
        ];
    }
}
