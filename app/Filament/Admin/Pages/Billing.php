<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;
use UnitEnum;

class Billing extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected string $view = 'filament.admin.pages.billing';

    protected static ?string $title = 'Billing';

    protected static ?int $navigationSort = 21;

    protected AdminBillingService $billingService;

    public function boot(AdminBillingService $billingService): void
    {
        $this->billingService = $billingService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/billing', navigate: false);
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

    #[On('admin-payment-amount-updated')]
    public function refreshBillingStats(): void
    {
        // Re-render stats after a payment amount change.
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
        $stats = $this->billingService->statsGlobal();

        return [
            'total_paid' => $stats['total_paid'],
            'total_paid_formatted' => PaymentTableRowFormatter::formatMoney($stats['total_paid']),
            'paid_count' => $stats['paid_count'],
            'failed_count' => $stats['failed_count'],
            'outstanding_count' => $stats['outstanding_count'],
        ];
    }
}
