<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Repositories\TransactionRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function transactionTherapist(string $email = 'tx-test@example.com'): User
{
    $user = User::factory()->therapist()->create(['email' => $email]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function incomeCategory(?int $therapistId = null): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => $therapistId, 'type' => TransactionType::Income->value, 'name' => 'Test Income Cat'],
    );
}

function expenseCategory(?int $therapistId = null): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => $therapistId, 'type' => TransactionType::Expense->value, 'name' => 'Test Expense Cat'],
    );
}

beforeEach(function (): void {
    (new TransactionCategorySeeder())->run();
});

// ── Create ─────────────────────────────────────────────────────────────────────

it('creates a transaction successfully', function (): void {
    $user      = transactionTherapist('create-tx@example.com');
    $profile   = $user->therapistProfile;
    $category  = incomeCategory(null);
    $service   = app(ITransactionService::class);

    $transaction = $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $category->id,
            type:                  TransactionType::Income,
            description:           'Test payment',
            amount:                100.50,
            transactionDate:       '2026-06-15',
        ),
        $profile->id,
    );

    expect($transaction)->toBeInstanceOf(Transaction::class)
        ->and($transaction->therapist_id)->toBe($profile->id)
        ->and((float) $transaction->amount)->toBe(100.50)
        ->and($transaction->description)->toBe('Test payment');
});

it('rejects amount <= 0', function (): void {
    $user    = transactionTherapist('zero-amount@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeCategory(null);
    $service = app(ITransactionService::class);

    expect(fn () => $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           null,
            amount:                0.0,
            transactionDate:       '2026-06-15',
        ),
        $profile->id,
    ))->toThrow(ValidationException::class);
});

it('rejects category/type mismatch on create', function (): void {
    $user    = transactionTherapist('type-mismatch@example.com');
    $profile = $user->therapistProfile;
    $cat     = expenseCategory(null);
    $service = app(ITransactionService::class);

    // Expense category used with Income type
    expect(fn () => $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           null,
            amount:                50.0,
            transactionDate:       '2026-06-15',
        ),
        $profile->id,
    ))->toThrow(ValidationException::class);
});

// ── Update ────────────────────────────────────────────────────────────────────

it('updates a transaction successfully', function (): void {
    $user    = transactionTherapist('update-tx@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeCategory(null);
    $service = app(ITransactionService::class);

    $tx = $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           'Original',
            amount:                100.0,
            transactionDate:       '2026-06-01',
        ),
        $profile->id,
    );

    $updated = $service->updateTransaction(
        $tx->id,
        new UpdateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           'Updated',
            amount:                200.0,
            transactionDate:       '2026-06-10',
        ),
        $profile->id,
    );

    expect($updated->description)->toBe('Updated')
        ->and((float) $updated->amount)->toBe(200.0);
});

it('throws 403 when therapist B tries to update therapist A transaction', function (): void {
    $userA    = transactionTherapist('owner-a@example.com');
    $profileA = $userA->therapistProfile;
    $userB    = transactionTherapist('owner-b@example.com');
    $profileB = $userB->therapistProfile;

    $cat = incomeCategory(null);
    $service = app(ITransactionService::class);

    $tx = $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           null,
            amount:                50.0,
            transactionDate:       '2026-06-01',
        ),
        $profileA->id,
    );

    expect(fn () => $service->updateTransaction(
        $tx->id,
        new UpdateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           null,
            amount:                99.0,
            transactionDate:       '2026-06-01',
        ),
        $profileB->id,
    ))->toThrow(AuthorizationException::class);
});

// ── Delete ────────────────────────────────────────────────────────────────────

it('deletes a transaction', function (): void {
    $user    = transactionTherapist('delete-tx@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeCategory(null);
    $service = app(ITransactionService::class);

    $tx = $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           null,
            amount:                50.0,
            transactionDate:       '2026-06-01',
        ),
        $profile->id,
    );

    $service->deleteTransaction($tx->id, $profile->id);

    expect(Transaction::find($tx->id))->toBeNull();
});

it('throws 403 when therapist B tries to delete therapist A transaction', function (): void {
    $userA    = transactionTherapist('del-owner-a@example.com');
    $profileA = $userA->therapistProfile;
    $userB    = transactionTherapist('del-owner-b@example.com');
    $profileB = $userB->therapistProfile;

    $cat     = incomeCategory(null);
    $service = app(ITransactionService::class);

    $tx = $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $cat->id,
            type:                  TransactionType::Income,
            description:           null,
            amount:                50.0,
            transactionDate:       '2026-06-01',
        ),
        $profileA->id,
    );

    expect(fn () => $service->deleteTransaction($tx->id, $profileB->id))
        ->toThrow(AuthorizationException::class);
});

// ── getStatementForPeriod math ────────────────────────────────────────────────

it('calculates statement totals and margin correctly', function (): void {
    $user    = transactionTherapist('statement-math@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeCategory(null);
    $expCat  = expenseCategory(null);
    $service = app(ITransactionService::class);

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    $service->createTransaction(
        new CreateTransactionData($incCat->id, TransactionType::Income, null, 1000.0, '2026-06-10'),
        $profile->id,
    );
    $service->createTransaction(
        new CreateTransactionData($expCat->id, TransactionType::Expense, null, 400.0, '2026-06-15'),
        $profile->id,
    );

    $statement = $service->getStatementForPeriod($profile->id, $from, $to, 'week');

    expect($statement->totalRevenue)->toBe(1000.0)
        ->and($statement->totalExpenses)->toBe(400.0)
        ->and($statement->netProfit)->toBe(600.0)
        ->and($statement->marginPercent)->toBe(60.0);
});

it('returns margin of 0 when revenue is zero', function (): void {
    $user    = transactionTherapist('zero-rev@example.com');
    $profile = $user->therapistProfile;
    $service = app(ITransactionService::class);

    $statement = $service->getStatementForPeriod(
        $profile->id,
        Carbon::parse('2026-06-01'),
        Carbon::parse('2026-06-30'),
        'week',
    );

    expect($statement->marginPercent)->toBe(0.0);
});

it('caches stat card totals only for the same period', function (): void {
    $user    = transactionTherapist('cache-hit@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeCategory(null);
    $expCat  = expenseCategory(null);
    $service = app(ITransactionService::class);
    $from    = Carbon::parse('2026-06-01');
    $to      = Carbon::parse('2026-06-30');

    $service->createTransaction(
        new CreateTransactionData($incCat->id, TransactionType::Income, null, 500.0, '2026-06-10'),
        $profile->id,
    );
    $service->createTransaction(
        new CreateTransactionData($expCat->id, TransactionType::Expense, null, 100.0, '2026-06-12'),
        $profile->id,
    );

    $first = $service->getCachedStatCardTotals($profile->id, $from, $to);
    expect(Cache::has(TransactionRepository::statCardCacheKey($profile->id, $from, $to)))->toBeTrue()
        ->and($first['totalRevenue'])->toBe(500.0)
        ->and($first['totalExpenses'])->toBe(100.0);

    Transaction::query()->where('therapist_id', $profile->id)->where('type', 'income')->update(['amount' => 999.0]);

    $cachedCards = $service->getCachedStatCardTotals($profile->id, $from, $to);
    $freshCharts = $service->getChartDataForPeriod($profile->id, $from, $to, 'week');

    expect($cachedCards['totalRevenue'])->toBe(500.0)
        ->and(collect($freshCharts['expenseBreakdown'])->sum('total'))->toBe(100.0);
});

it('busts stat card cache when a transaction is mutated', function (): void {
    $user    = transactionTherapist('cache-bust@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeCategory(null);
    $service = app(ITransactionService::class);
    $from    = Carbon::parse('2026-06-01');
    $to      = Carbon::parse('2026-06-30');

    $tx = $service->createTransaction(
        new CreateTransactionData($incCat->id, TransactionType::Income, null, 500.0, '2026-06-10'),
        $profile->id,
    );

    $service->getCachedStatCardTotals($profile->id, $from, $to);

    $service->updateTransaction(
        $tx->id,
        new UpdateTransactionData($incCat->id, TransactionType::Income, null, 750.0, '2026-06-10'),
        $profile->id,
    );

    $fresh = $service->getCachedStatCardTotals($profile->id, $from, $to);
    expect($fresh['totalRevenue'])->toBe(750.0);
});

it('does not cache chart data or pdf statement totals', function (): void {
    $user    = transactionTherapist('no-chart-cache@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeCategory(null);
    $service = app(ITransactionService::class);
    $from    = Carbon::parse('2026-06-01');
    $to      = Carbon::parse('2026-06-30');

    $service->createTransaction(
        new CreateTransactionData($incCat->id, TransactionType::Income, null, 500.0, '2026-06-10'),
        $profile->id,
    );

    $service->getCachedStatCardTotals($profile->id, $from, $to);

    expect(Cache::has(TransactionRepository::statCardCacheKey($profile->id, $from, $to)))->toBeTrue();

    Transaction::query()->where('therapist_id', $profile->id)->update(['amount' => 900.0]);

    $statement = $service->getStatementForPeriod($profile->id, $from, $to, 'week');
    $charts    = $service->getChartDataForPeriod($profile->id, $from, $to, 'week');

    expect($statement->totalRevenue)->toBe(900.0)
        ->and(collect($charts['series'])->sum('income'))->toBe(900.0);
});

it('rolls expense breakdown into top 4 plus Other when more than 4 categories have spend', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = transactionTherapist('breakdown-top4@example.com');
    $profile = $user->therapistProfile;
    $service = app(ITransactionService::class);
    $from    = Carbon::parse('2026-06-01');
    $to      = Carbon::parse('2026-06-30');

    $amounts = [
        'Rent'          => 500.0,
        'Supplies'      => 400.0,
        'Electricity'   => 300.0,
        'Equipment'     => 200.0,
        'Salaries'      => 100.0,
        'Other Expense' => 50.0,
    ];

    foreach ($amounts as $name => $amount) {
        $cat = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('name', $name)
            ->firstOrFail();

        Transaction::create([
            'therapist_id'            => $profile->id,
            'transaction_category_id' => $cat->id,
            'type'                    => 'expense',
            'amount'                  => $amount,
            'transaction_date'        => '2026-06-10',
        ]);
    }

    $breakdown = collect($service->getChartDataForPeriod($profile->id, $from, $to, 'week')['expenseBreakdown']);

    expect($breakdown)->toHaveCount(5)
        ->and($breakdown->pluck('category')->take(4)->all())->toBe(['Rent', 'Supplies', 'Electricity', 'Equipment'])
        ->and($breakdown->last()['category'])->toBe('Other')
        ->and($breakdown->last()['total'])->toBe(150.0);

    Carbon::setTestNow();
});

it('shows only real categories in expense breakdown when four or fewer have spend', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = transactionTherapist('breakdown-few@example.com');
    $profile = $user->therapistProfile;
    $service = app(ITransactionService::class);
    $from    = Carbon::parse('2026-06-01');
    $to      = Carbon::parse('2026-06-30');

    foreach (['Rent' => 500.0, 'Supplies' => 300.0, 'Electricity' => 100.0] as $name => $amount) {
        $cat = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('name', $name)
            ->firstOrFail();

        Transaction::create([
            'therapist_id'            => $profile->id,
            'transaction_category_id' => $cat->id,
            'type'                    => 'expense',
            'amount'                  => $amount,
            'transaction_date'        => '2026-06-10',
        ]);
    }

    $breakdown = collect($service->getChartDataForPeriod($profile->id, $from, $to, 'week')['expenseBreakdown']);

    expect($breakdown)->toHaveCount(3)
        ->and($breakdown->pluck('category')->all())->toBe(['Rent', 'Supplies', 'Electricity'])
        ->and($breakdown->pluck('category')->contains('Other'))->toBeFalse();

    Carbon::setTestNow();
});
