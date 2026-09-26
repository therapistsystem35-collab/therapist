<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Finance\Services\TransactionService;
use App\Filament\Physio\Concerns\ManagesIncomeStatementTransactions;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class IncomeStatementTransactionsTable extends Component
{
    use ManagesIncomeStatementTransactions;

    protected TransactionService $transactionService;

    protected TransactionCategoryService $categoryService;

    public function boot(
        TransactionService $transactionService,
        TransactionCategoryService $categoryService,
    ): void {
        $this->transactionService = $transactionService;
        $this->categoryService = $categoryService;
    }

    public function mount(
        ?string $statementPeriod = null,
        ?string $statementDateFrom = null,
        ?string $statementDateTo = null,
    ): void {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->mountIncomeStatementTransactions();
        $this->syncFromStatementPeriod(
            $statementPeriod ?? 'monthly',
            $statementDateFrom,
            $statementDateTo,
        );
    }

    public function updated(string $propertyName): void
    {
        $this->handleTransactionPropertyUpdated($propertyName);
    }

    public function render(): View
    {
        return view(
            'filament.physio.livewire.income-statement-transactions-table',
            $this->getTransactionsViewData(),
        );
    }
}
