<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Subscriptions\Interface\Services\ITherapistBillingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class TherapistPaymentsTable extends Component
{
    use WithPagination;

    public string $paymentStatusFilter = 'all';

    public string $paymentOrderFilter = 'newest';

    public int $paymentPerPage = 10;

    private ITherapistBillingService $billingService;

    public function boot(ITherapistBillingService $billingService): void
    {
        $this->billingService = $billingService;
    }

    public function updatedPaymentStatusFilter(): void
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

    public function clearFilters(): void
    {
        $this->paymentStatusFilter = 'all';
        $this->paymentOrderFilter = 'newest';
        $this->paymentPerPage = 10;
        $this->resetPage();
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshPayments(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $therapistUserId = Auth::id();

        if ($therapistUserId === null) {
            return view('filament.physio.livewire.therapist-payments-table', [
                'paymentsPaginator' => null,
                'paymentRows' => [],
                'paymentsMatchingCount' => 0,
                'paymentsUnfilteredCount' => 0,
            ]);
        }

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

        $filters = [
            'status' => $status,
            'order' => $order,
        ];

        $paginator = $this->billingService->paginateForTherapist(
            (int) $therapistUserId,
            $filters,
            $perPage,
            $this->getPage(),
        );

        if ($paginator->isEmpty() && $paginator->total() > 0 && $this->getPage() > 1) {
            $this->resetPage();
            $paginator = $this->billingService->paginateForTherapist(
                (int) $therapistUserId,
                $filters,
                $perPage,
                $this->getPage(),
            );
        }

        $paymentsUnfilteredCount = $this->billingService->countForTherapist((int) $therapistUserId);

        return view('filament.physio.livewire.therapist-payments-table', [
            'paymentsPaginator' => $paginator,
            'paymentRows' => $paginator->items(),
            'paymentsMatchingCount' => (int) $paginator->total(),
            'paymentsUnfilteredCount' => $paymentsUnfilteredCount,
        ]);
    }
}
