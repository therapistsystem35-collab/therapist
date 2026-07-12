<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Interface\Services\IAdminBillingService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminPaymentsTable extends Component
{
    public string $paymentSearch = '';

    public string $paymentStatusFilter = 'all';

    public string $paymentPlanFilter = 'all';

    public string $paymentOrderFilter = 'newest';

    private IAdminBillingService $billingService;

    public function boot(IAdminBillingService $billingService): void
    {
        $this->billingService = $billingService;
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshPayments(): void
    {
        // Re-render via Livewire event.
    }

    public function render(): View
    {
        $order = $this->paymentOrderFilter === 'oldest' ? 'oldest' : 'newest';

        $status = in_array($this->paymentStatusFilter, [
            'all',
            'paid',
            'failed',
            'pending',
            'overdue',
            'refunded',
        ], true)
            ? $this->paymentStatusFilter
            : 'all';

        $planFilter = $this->paymentPlanFilter === 'all' || $this->paymentPlanFilter === ''
            ? 'all'
            : $this->paymentPlanFilter;

        $paymentRows = $this->billingService->listAll([
            'status' => $status,
            'order' => $order,
            'search' => trim($this->paymentSearch),
            'plan_id' => $planFilter,
        ])->all();

        $planOptions = SubscriptionPlan::query()
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('filament.admin.livewire.admin-payments-table', [
            'paymentRows' => $paymentRows,
            'paymentsTotalCount' => $this->billingService->countAll(),
            'planOptions' => $planOptions,
        ]);
    }
}
