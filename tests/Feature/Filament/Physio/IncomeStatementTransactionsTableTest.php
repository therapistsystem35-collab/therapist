<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\IncomeStatementTransactionsTable;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function incomeStatementTxUser(string $email = 'is-tx@example.com'): User
{
    $user = User::factory()->therapist()->create([
        'email' => $email,
        'password' => Hash::make('password'),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function incomeStatementTxIncomeCat(?int $therapistId = null): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => $therapistId, 'type' => 'income', 'name' => 'Session Fees'],
    );
}

function incomeStatementTxExpenseCat(?int $therapistId = null): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => $therapistId, 'type' => 'expense', 'name' => 'Rent'],
    );
}

beforeEach(function (): void {
    (new TransactionCategorySeeder)->run();
});

it('creates a transaction successfully', function (): void {
    $user = incomeStatementTxUser('is-tx-create@example.com');
    $cat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'income')
        ->set('createData.transactionCategoryId', (string) $cat->id)
        ->set('createData.description', 'Test session')
        ->set('createData.amount', '150.00')
        ->set('createData.transactionDate', '2026-06-15')
        ->call('saveTransaction')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');

    expect(Transaction::where('therapist_id', $user->id)->where('amount', 150.00)->exists())->toBeTrue();
});

it('fails create validation with no amount', function (): void {
    $user = incomeStatementTxUser('is-tx-no-amount@example.com');
    $cat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'income')
        ->set('createData.transactionCategoryId', (string) $cat->id)
        ->set('createData.amount', '')
        ->set('createData.transactionDate', '2026-06-15')
        ->call('saveTransaction')
        ->assertHasErrors(['createData.amount']);
});

it('quick entry category dropdown only shows income categories when type is income', function (): void {
    $user = incomeStatementTxUser('is-tx-cat-income@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type' => 'expense',
        'name' => 'Private Expense Cat',
    ]);

    $categories = Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'income')
        ->viewData('createCategories');

    $names = array_column($categories, 'name');

    expect($names)->toContain('Session Fees')
        ->and($names)->not->toContain('Rent')
        ->and($names)->not->toContain('Private Expense Cat');
});

it('quick entry category dropdown only shows expense categories when type is expense', function (): void {
    $user = incomeStatementTxUser('is-tx-cat-expense@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type' => 'income',
        'name' => 'Private Income Cat',
    ]);

    $categories = Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'expense')
        ->viewData('createCategories');

    $names = array_column($categories, 'name');

    expect($names)->toContain('Rent')
        ->and($names)->not->toContain('Session Fees')
        ->and($names)->not->toContain('Private Income Cat');
});

it('switching type immediately refilters the category dropdown', function (): void {
    $user = incomeStatementTxUser('is-tx-cat-switch@example.com');
    $this->actingAs($user);

    $component = Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'income');

    $incomeNames = array_column($component->viewData('createCategories'), 'name');
    expect($incomeNames)->toContain('Session Fees')
        ->and($incomeNames)->not->toContain('Rent');

    $component->set('createData.type', 'expense');
    $expenseNames = array_column($component->viewData('createCategories'), 'name');
    expect($expenseNames)->toContain('Rent')
        ->and($expenseNames)->not->toContain('Session Fees');
});

it('a therapist custom category never appears in another therapist dropdown', function (): void {
    $userA = incomeStatementTxUser('is-tx-cat-owner-a@example.com');
    $userB = incomeStatementTxUser('is-tx-cat-owner-b@example.com');
    $profileA = $userA->therapistProfile;

    TransactionCategory::create([
        'therapist_id' => $profileA->user_id,
        'type' => 'income',
        'name' => 'Therapist A Only Fee',
    ]);

    $this->actingAs($userB);

    $categories = Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'income')
        ->viewData('createCategories');

    expect(array_column($categories, 'name'))->not->toContain('Therapist A Only Fee');
});

it('edits a transaction via submitEditTransactionFromClient', function (): void {
    $user = incomeStatementTxUser('is-tx-edit@example.com');
    $cat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    $tx = Transaction::create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $cat->id,
        'type' => 'income',
        'description' => 'Original',
        'amount' => '100.00',
        'transaction_date' => '2026-06-10',
    ]);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->call('submitEditTransactionFromClient', $tx->id, [
            'type' => 'income',
            'transactionCategoryId' => (string) $cat->id,
            'description' => 'Edited',
            'amount' => '200.00',
            'transactionDate' => '2026-06-12',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');

    $tx->refresh();
    expect($tx->description)->toBe('Edited')
        ->and((float) $tx->amount)->toBe(200.0);
});

it('deletes a transaction', function (): void {
    $user = incomeStatementTxUser('is-tx-delete@example.com');
    $cat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    $tx = Transaction::create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $cat->id,
        'type' => 'income',
        'description' => 'To delete',
        'amount' => '75.00',
        'transaction_date' => '2026-06-05',
    ]);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->call('openDeleteModal', $tx->id)
        ->call('deleteTransaction')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');

    expect(Transaction::find($tx->id))->toBeNull();
});

it('paginates transactions with cursor state', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementTxUser('is-tx-cursor@example.com');
    $incCat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    for ($i = 1; $i <= 25; $i++) {
        Transaction::create([
            'therapist_id' => $user->id,
            'transaction_category_id' => $incCat->id,
            'type' => 'income',
            'amount' => '10.00',
            'transaction_date' => '2026-06-'.str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT),
        ]);
    }

    $component = Livewire::test(IncomeStatementTransactionsTable::class)
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    $transactions = $component->get('transactions');
    $encodedNext = $transactions->nextCursor()?->encode();

    expect($transactions->count())->toBe(20)
        ->and($encodedNext)->not->toBeNull();

    $component->call('nextPage', $encodedNext)
        ->assertSet('cursor', $encodedNext)
        ->assertSet('currentPage', 2);

    expect($component->get('transactions')->count())->toBe(5);

    $component->call('resetCursor')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    Carbon::setTestNow();
});

it('resets cursor and syncs range when finance-period-changed is dispatched', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementTxUser('is-tx-cursor-reset@example.com');
    $incCat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    for ($i = 1; $i <= 25; $i++) {
        Transaction::create([
            'therapist_id' => $user->id,
            'transaction_category_id' => $incCat->id,
            'type' => 'income',
            'amount' => '10.00',
            'transaction_date' => '2026-06-'.str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT),
        ]);
    }

    $component = Livewire::test(IncomeStatementTransactionsTable::class);

    $encodedNext = $component->get('transactions')->nextCursor()?->encode();
    $component->call('nextPage', $encodedNext)
        ->assertSet('currentPage', 2);

    $component->dispatch('finance-period-changed', period: 'weekly')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1)
        ->assertSet('transactionsFilter', 'weekly');

    Carbon::setTestNow();
});

it('syncs table range from statement weekly / monthly / yearly / custom', function (): void {
    Carbon::setTestNow('2026-06-10');

    $user = incomeStatementTxUser('is-tx-filter-options@example.com');
    $incCat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '10.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '20.00', 'transaction_date' => '2026-06-01',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '30.00', 'transaction_date' => '2026-05-15',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '40.00', 'transaction_date' => '2025-12-01',
    ]);

    $component = Livewire::test(IncomeStatementTransactionsTable::class);

    $component->call('syncFromStatementPeriod', 'weekly');
    expect($component->get('transactionCount'))->toBe(1);

    $component->call('syncFromStatementPeriod', 'monthly');
    expect($component->get('transactionCount'))->toBe(2);

    $component->call('syncFromStatementPeriod', 'yearly');
    expect($component->get('transactionCount'))->toBe(3);

    $component->call('syncFromStatementPeriod', 'monthly', '2026-06-01', '2026-06-01')
        ->assertSet('transactionsFilter', 'custom');
    expect($component->get('transactionCount'))->toBe(1);

    Carbon::setTestNow();
});

it('changing statement period sync resets cursor pagination', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementTxUser('is-tx-filter-cursor@example.com');
    $incCat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    for ($i = 1; $i <= 25; $i++) {
        Transaction::create([
            'therapist_id' => $user->id,
            'transaction_category_id' => $incCat->id,
            'type' => 'income',
            'amount' => '10.00',
            'transaction_date' => '2026-06-'.str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT),
        ]);
    }

    $component = Livewire::test(IncomeStatementTransactionsTable::class)
        ->call('syncFromStatementPeriod', 'monthly');

    $encodedNext = $component->get('transactions')->nextCursor()?->encode();
    expect($encodedNext)->not->toBeNull();

    $component
        ->call('nextPage', $encodedNext)
        ->assertSet('currentPage', 2)
        ->call('syncFromStatementPeriod', 'yearly')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1)
        ->assertSet('transactionsFilter', 'yearly');

    Carbon::setTestNow();
});

it('yearly sync returns year-bounded rows and still paginates', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementTxUser('is-tx-filter-all@example.com');
    $incCat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    for ($i = 1; $i <= 22; $i++) {
        Transaction::create([
            'therapist_id' => $user->id,
            'transaction_category_id' => $incCat->id,
            'type' => 'income',
            'amount' => '5.00',
            'transaction_date' => $i <= 11 ? '2026-05-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)
                : '2026-06-'.str_pad((string) ($i - 11), 2, '0', STR_PAD_LEFT),
        ]);
    }

    $component = Livewire::test(IncomeStatementTransactionsTable::class)
        ->call('syncFromStatementPeriod', 'yearly');

    expect($component->get('transactionCount'))->toBe(22)
        ->and($component->get('transactions')->count())->toBe(20)
        ->and($component->get('transactions')->hasMorePages())->toBeTrue();

    $encodedNext = $component->get('transactions')->nextCursor()?->encode();
    $component->call('nextPage', $encodedNext);

    expect($component->get('transactions')->count())->toBe(2);

    Carbon::setTestNow();
});

it('mount accepts statement period props from the parent page', function (): void {
    Carbon::setTestNow('2026-06-10');

    $user = incomeStatementTxUser('is-tx-mount-props@example.com');
    $incCat = incomeStatementTxIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '10.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '20.00', 'transaction_date' => '2026-05-01',
    ]);

    Livewire::test(IncomeStatementTransactionsTable::class, [
        'statementPeriod' => 'weekly',
    ])
        ->assertSet('transactionsFilter', 'weekly');

    expect(
        Livewire::test(IncomeStatementTransactionsTable::class, [
            'statementPeriod' => 'weekly',
        ])->get('transactionCount')
    )->toBe(1);

    Livewire::test(IncomeStatementTransactionsTable::class, [
        'statementPeriod' => 'monthly',
        'statementDateFrom' => '2026-06-01',
        'statementDateTo' => '2026-06-01',
    ])
        ->assertSet('transactionsFilter', 'custom')
        ->assertSet('transactionsFilterFrom', '2026-06-01')
        ->assertSet('transactionsFilterTo', '2026-06-01');

    Carbon::setTestNow();
});

it('clears Quick Entry category selection when finance-categories-changed reports a deleted id', function (): void {
    $user = incomeStatementTxUser('is-tx-cat-clear@example.com');
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $user->id,
        'type' => 'expense',
        'name' => 'Disposable',
    ]);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'expense')
        ->set('createData.transactionCategoryId', (string) $custom->id)
        ->dispatch('finance-categories-changed', type: 'expense', deletedCategoryId: $custom->id)
        ->assertSet('createData.transactionCategoryId', '');
});

it('includes renamed custom categories in Quick Entry options', function (): void {
    $user = incomeStatementTxUser('is-tx-cat-rename@example.com');
    $this->actingAs($user);

    TransactionCategory::create([
        'therapist_id' => $user->id,
        'type' => 'expense',
        'name' => 'New Label',
    ]);

    $createCategories = Livewire::test(IncomeStatementTransactionsTable::class)
        ->set('createData.type', 'expense')
        ->viewData('createCategories');

    expect(collect($createCategories)->pluck('name')->contains('New Label'))->toBeTrue();
});

it('forbids editing another therapist transaction via submitEditTransactionFromClient', function (): void {
    $owner = incomeStatementTxUser('owner-tx-auth@example.com');
    $intruder = incomeStatementTxUser('intruder-tx-auth@example.com');
    $cat = incomeStatementTxIncomeCat();

    $tx = Transaction::create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $cat->id,
        'type' => 'income',
        'description' => 'Owner tx',
        'amount' => '100.00',
        'transaction_date' => '2026-06-10',
    ]);

    $this->actingAs($intruder);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->call('submitEditTransactionFromClient', $tx->id, [
            'type' => 'income',
            'transactionCategoryId' => (string) $cat->id,
            'description' => 'Hacked',
            'amount' => '500.00',
            'transactionDate' => '2026-06-12',
        ])
        ->assertForbidden();
});

it('forbids deleting another therapist transaction via deleteTransaction', function (): void {
    $owner = incomeStatementTxUser('owner-del-auth@example.com');
    $intruder = incomeStatementTxUser('intruder-del-auth@example.com');
    $cat = incomeStatementTxIncomeCat();

    $tx = Transaction::create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $cat->id,
        'type' => 'income',
        'description' => 'Owner tx',
        'amount' => '100.00',
        'transaction_date' => '2026-06-10',
    ]);

    $this->actingAs($intruder);

    Livewire::test(IncomeStatementTransactionsTable::class)
        ->call('openDeleteModal', $tx->id)
        ->call('deleteTransaction')
        ->assertForbidden();
});
