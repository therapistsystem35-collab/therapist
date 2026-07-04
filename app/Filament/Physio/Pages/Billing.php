<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Subscriptions\Interface\Services\ITherapistBillingService;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class Billing extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'Billing';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'billing';

    protected string $view = 'filament.physio.pages.billing';

    protected ITherapistBillingService $billingService;

    public function boot(ITherapistBillingService $billingService): void
    {
        $this->billingService = $billingService;
    }

    public function getTitle(): string
    {
        return 'Billing';
    }

    public function getSubheading(): ?string
    {
        return 'Your subscription payment history.';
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
