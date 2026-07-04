<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Interface\Services\IAdminBillingService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class AdminPaymentsTable extends Component
{
    use WithPagination;

    public string $paymentSearch = '';

    public string $paymentStatusFilter = 'all';

    public string $paymentPlanFilter = 'all';

    public string $paymentOrderFilter = 'newest';

    public int $paymentPerPage = 10;

    private IAdminBillingService $billingService;

    public function boot(IAdminBillingService $billingService): void
    {
        $this->billingService = $billingService;
    }

    public function updatedPaymentSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentPlanFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentOrderFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentPerPage(): void
    {
        $this->resetPage();
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshPayments(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $perPage = in_array($this->paymentPerPage, [10, 25, 50], true)
            ? $this->paymentPerPage
            : 10;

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

        $paginator = $this->billingService->paginateAll(
            [
                'status' => $status,
                'order' => $order,
                'search' => trim($this->paymentSearch),
                'plan_id' => $planFilter,
            ],
            $perPage,
            $this->getPage(),
        );

        $planOptions = SubscriptionPlan::query()
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('filament.admin.livewire.admin-payments-table', [
            'paymentsPaginator' => $paginator,
            'paymentRows' => $paginator->items(),
            'paymentsTotalCount' => $this->billingService->countAll(),
            'planOptions' => $planOptions,
        ]);
    }
}
