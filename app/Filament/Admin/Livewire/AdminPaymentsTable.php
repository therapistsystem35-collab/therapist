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

    private const int PER_PAGE = 25;

    public string $paymentSearch = '';

    public string $paymentStatusFilter = 'all';

    public string $paymentPlanFilter = 'all';

    public string $paymentOrderFilter = 'newest';

    private IAdminBillingService $billingService;

    public function boot(IAdminBillingService $billingService): void
    {
        $this->billingService = $billingService;
    }

    public function updatedPaymentSearch(string $value): void
    {
        $this->paymentSearch = trim($value);
        $this->resetPage();
    }

    public function updatedPaymentStatusFilter(string $value): void
    {
        $this->paymentStatusFilter = $value !== '' ? $value : 'all';
        $this->resetPage();
    }

    public function updatedPaymentPlanFilter(string $value): void
    {
        $this->paymentPlanFilter = $value !== '' ? $value : 'all';
        $this->resetPage();
    }

    public function updatedPaymentOrderFilter(string $value): void
    {
        $this->paymentOrderFilter = $value === 'oldest' ? 'oldest' : 'newest';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->paymentSearch = '';
        $this->paymentStatusFilter = 'all';
        $this->paymentPlanFilter = 'all';
        $this->paymentOrderFilter = 'newest';
        $this->resetPage();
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

        $filters = [
            'status' => $status,
            'order' => $order,
            'search' => trim($this->paymentSearch),
            'plan_id' => $planFilter,
        ];

        $paginator = $this->billingService->paginateAll($filters, self::PER_PAGE, $this->getPage());

        if ($paginator->isEmpty() && $paginator->total() > 0) {
            $this->resetPage();
            $paginator = $this->billingService->paginateAll($filters, self::PER_PAGE, $this->getPage());
        }

        $planOptions = SubscriptionPlan::query()
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('filament.admin.livewire.admin-payments-table', [
            'paginator' => $paginator,
            'paymentsMatchingCount' => $paginator->total(),
            'paymentsUnfilteredCount' => $this->billingService->countAll(),
            'planOptions' => $planOptions,
        ]);
    }
}
