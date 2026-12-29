<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncodedCursor;
use App\Core\Support\EncryptedId;
use App\Core\Support\PhysioUiPrefs;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Requests\StatementPeriodRules;
use App\Domains\Finance\Requests\TransactionRules;
use App\Domains\Finance\Services\IncomeStatementReportService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\Requests\TherapistCurrencyRules;
use App\Http\Data\Physio\Income\IncomeStatementViewData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio income statement (F15). Statement totals come from IncomeStatementReportService.
 * The transactions list is a cursor page. Accounting Quick Entry creates, edits and deletes rows.
 */
final class PhysioIncomeStatementController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly IncomeStatementReportService $report,
        private readonly IncomeStatementPeriodResolver $periods,
        private readonly TransactionService $transactions,
        private readonly UpdateTherapistCurrencyAction $currency,
    ) {}

    public function show(Request $request): JsonResponse
    {
        Gate::authorize('viewStatement', Transaction::class);

        [$period, $dateFrom, $dateTo] = PhysioPeriodInput::read($request);
        $therapistId = (int) auth()->id();
        $criteria = new IncomeStatementPeriodCriteria($period, $dateFrom, $dateTo);
        $range = $this->periods->resolve($criteria);
        $profile = auth()->user()?->therapistProfile;
        $cursor = EncodedCursor::read($request->input('cursor'));

        return new JsonResponse(['data' => IncomeStatementViewData::forStatement(
            statement: $this->report->execute($therapistId, $criteria),
            range: $range,
            period: $period,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            currency: (string) ($profile?->currency ?? 'USD'),
            lbpRate: (float) ($profile?->lbp_rate ?? 90000.0),
            transactions: $this->transactions->listTransactions($therapistId, $range->from, $range->to, self::PER_PAGE, $cursor),
            transactionsTotal: $this->transactions->countTransactions($therapistId, $range->from, $range->to),
        )]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Transaction::class);

        $fields = $this->validatedTransaction($request);
        $transaction = $this->transactions->createTransaction(
            new CreateTransactionData(
                transactionCategoryId: $fields['categoryId'],
                type: $fields['type'],
                description: $fields['description'],
                amount: $fields['amount'],
                transactionDate: $fields['transactionDate'],
            ),
            (int) auth()->id(),
        );

        return MutationResultResource::created((int) $transaction->id);
    }

    public function update(Request $request, string $transaction): JsonResponse
    {
        $model = $this->findTransaction($transaction);
        Gate::authorize('update', $model);

        $fields = $this->validatedTransaction($request);
        $this->transactions->updateTransaction(
            (int) $model->id,
            new UpdateTransactionData(
                transactionCategoryId: $fields['categoryId'],
                type: $fields['type'],
                description: $fields['description'],
                amount: $fields['amount'],
                transactionDate: $fields['transactionDate'],
            ),
            (int) auth()->id(),
        );

        return MutationResultResource::updated();
    }

    public function destroy(string $transaction): JsonResponse
    {
        $model = $this->findTransaction($transaction);
        Gate::authorize('delete', $model);
        $this->transactions->deleteTransaction((int) $model->id, (int) auth()->id());

        return MutationResultResource::deleted();
    }

    public function updateCurrency(Request $request): JsonResponse
    {
        $profile = auth()->user()?->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $data = $request->validate(TherapistCurrencyRules::rules());

        $this->currency->execute(new UpdateTherapistCurrencyData(
            therapistUserId: (int) auth()->id(),
            currency: (string) $data['currency'],
            lbpRate: (float) ($profile->lbp_rate ?? 90000.0),
        ));

        return MutationResultResource::of([
            'currency' => (string) $data['currency'],
            'symbol' => CurrencyHelper::symbol((string) $data['currency']),
        ]);
    }

    public function rememberPeriod(Request $request): JsonResponse
    {
        $data = $request->validate(StatementPeriodRules::rememberRules());

        PhysioUiPrefs::rememberDefaultPeriod((string) $data['period']);

        return MutationResultResource::of(['period' => (string) $data['period']]);
    }

    /**
     * @return array{type: TransactionType, categoryId: int, description: ?string, amount: float, transactionDate: string}
     */
    private function validatedTransaction(Request $request): array
    {
        $data = $request->validate(TransactionRules::store(), TransactionRules::messages());
        $profile = auth()->user()?->therapistProfile;
        $currency = (string) ($profile?->currency ?? 'USD');
        $lbpRate = (float) ($profile?->lbp_rate ?? 90000.0);

        $displayAmount = (float) CurrencyHelper::normalizeAmountInput((string) $data['amount']);
        if ($displayAmount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Amount must be greater than zero.',
            ]);
        }

        $storageAmount = CurrencyHelper::resolveStorageAmount($displayAmount, $currency, $lbpRate);
        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'amount' => 'Amount must be greater than zero.',
            ]);
        }

        $description = trim((string) ($data['description'] ?? ''));

        return [
            'type' => TransactionType::from((string) $data['type']),
            'categoryId' => (int) EncryptedId::tryDecode((string) $data['transaction_category_id']),
            'description' => $description === '' ? null : $description,
            'amount' => $storageAmount,
            'transactionDate' => (string) $data['transaction_date'],
        ];
    }

    private function findTransaction(string $encrypted): Transaction
    {
        $model = $this->transactions->findTransactionById(EncryptedId::decode($encrypted));

        if ($model === null) {
            abort(404, 'That transaction is no longer available.');
        }

        return $model;
    }
}
