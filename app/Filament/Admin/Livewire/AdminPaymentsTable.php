<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Actions\UpdatePaymentAmountAction;
use App\Domains\Subscriptions\DTO\UpdatePaymentAmountData;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Interface\Services\IAdminBillingService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class AdminPaymentsTable extends Component
{
    use AuthorizesRequests;
    use NotifiesWithFilament;
    use WithPagination;

    private const int PER_PAGE = 25;

    public string $paymentSearch = '';

    public string $paymentStatusFilter = 'all';

    public string $paymentPlanFilter = 'all';

    public string $paymentOrderFilter = 'newest';

    public ?int $editingPaymentId = null;

    /**
     * @var array{amount: string}
     */
    public array $editData = [
        'amount' => '',
    ];

    private IAdminBillingService $billingService;

    private IPaymentRepository $paymentRepository;

    private UpdatePaymentAmountAction $updatePaymentAmountAction;

    public function boot(
        IAdminBillingService $billingService,
        IPaymentRepository $paymentRepository,
        UpdatePaymentAmountAction $updatePaymentAmountAction,
    ): void {
        $this->billingService = $billingService;
        $this->paymentRepository = $paymentRepository;
        $this->updatePaymentAmountAction = $updatePaymentAmountAction;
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

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingPaymentId = null;
        $this->editData = [
            'amount' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditAmountFromClient(int $paymentId, array $clientEditData): void
    {
        if ($paymentId <= 0) {
            return;
        }

        $this->editingPaymentId = $paymentId;
        $this->editData = [
            'amount' => isset($clientEditData['amount']) ? (string) $clientEditData['amount'] : '',
        ];

        $this->updatePaymentAmount();
    }

    public function updatePaymentAmount(): void
    {
        if ($this->editingPaymentId === null || $this->editingPaymentId <= 0) {
            return;
        }

        $payment = $this->paymentRepository->findById($this->editingPaymentId);

        $this->authorize('update', $payment);

        try {
            $this->validate($this->editAmountRules(), $this->editAmountMessages(), [
                'editData.amount' => 'amount',
            ]);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $this->updatePaymentAmountAction->execute(new UpdatePaymentAmountData(
            paymentId: (int) $this->editingPaymentId,
            amount: (float) $this->editData['amount'],
        ));

        $this->resetEditForm();

        $this->notifySuccess('Payment amount updated');

        $this->dispatch('close-edit-payment-amount-modal');
        $this->dispatch('admin-payment-amount-updated');
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshPayments(): void
    {
        // Re-render via Livewire event.
    }

    public function render(): View
    {
        $paginator = $this->paginatePayments();

        if ($paginator->isEmpty() && $paginator->total() > 0) {
            $this->resetPage();
            $paginator = $this->paginatePayments();
        }

        $planOptions = SubscriptionPlan::query()
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('filament.admin.livewire.admin-payments-table', [
            'paginator' => $paginator,
            'paymentsMatchingCount' => $paginator->total(),
            'paymentsUnfilteredCount' => $this->billingService->countAll(),
            'planOptions' => $planOptions,
            'paymentRowsById' => $this->paymentRowsById($paginator),
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function paymentRowsById(LengthAwarePaginator $paginator): array
    {
        $rows = [];

        foreach ($paginator as $row) {
            if (! is_array($row) || ! isset($row['id'])) {
                continue;
            }

            $rows[(string) $row['id']] = [
                'id' => (int) $row['id'],
                'amount' => (string) ($row['amount_raw'] ?? ''),
                'currency' => (string) ($row['currency'] ?? 'USD'),
                'therapist_name' => (string) ($row['therapist_name_full'] ?? $row['therapist_name'] ?? ''),
                'plan_name' => (string) ($row['plan_name_full'] ?? $row['plan_name'] ?? ''),
                'invoice_number' => (string) (($row['invoice_number_title'] ?? '') !== ''
                    ? $row['invoice_number_title']
                    : ($row['invoice_number'] ?? '')),
            ];
        }

        return $rows;
    }

    private function paginatePayments(): LengthAwarePaginator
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

        return $this->billingService->paginateAll([
            'status' => $status,
            'order' => $order,
            'search' => trim($this->paymentSearch),
            'plan_id' => $planFilter,
        ], self::PER_PAGE, $this->getPage());
    }

    /**
     * @return array<string, list<string>>
     */
    private function editAmountRules(): array
    {
        return [
            'editData.amount' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function editAmountMessages(): array
    {
        return [
            'editData.amount.required' => 'Enter a payment amount.',
            'editData.amount.numeric' => 'Amount must be a number.',
            'editData.amount.min' => 'Amount cannot be negative.',
            'editData.amount.max' => 'Amount is too large.',
            'editData.amount.decimal' => 'Amount can have at most two decimal places.',
        ];
    }
}
