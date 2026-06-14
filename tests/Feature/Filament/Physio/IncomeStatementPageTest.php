<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function incomeStatementUser(string $email = 'is-test@example.com'): User
{
    $user = User::factory()->therapist()->create([
        'email'    => $email,
        'password' => Hash::make('password'),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function seedSystemCats(): void
{
    (new TransactionCategorySeeder())->run();
}

function incomeStatementIncomeCat(?int $therapistId = null): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => $therapistId, 'type' => 'income', 'name' => 'Session Fees'],
    );
}

function incomeStatementExpenseCat(?int $therapistId = null): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => $therapistId, 'type' => 'expense', 'name' => 'Rent'],
    );
}

beforeEach(function (): void {
    seedSystemCats();
});

// ── Page load ─────────────────────────────────────────────────────────────────

it('loads the income statement page for a physio therapist', function (): void {
    $user = incomeStatementUser('is-load@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->assertSuccessful()
        ->assertSet('period', 'monthly');
});

// ── Period filter ─────────────────────────────────────────────────────────────

it('switches to weekly period', function (): void {
    $user = incomeStatementUser('is-weekly@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'weekly')
        ->assertSet('period', 'weekly');
});

it('switches to yearly period', function (): void {
    $user = incomeStatementUser('is-yearly@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'yearly')
        ->assertSet('period', 'yearly');
});

it('applies custom date range', function (): void {
    $user = incomeStatementUser('is-custom@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-03-31')
        ->assertSet('dateFrom', '2026-01-01')
        ->assertSet('dateTo', '2026-03-31');
});

it('clears custom date range', function (): void {
    $user = incomeStatementUser('is-clear@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-03-31')
        ->call('clearDateRange')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '');
});

// ── Add transaction ───────────────────────────────────────────────────────────

it('creates a transaction successfully', function (): void {
    $user    = incomeStatementUser('is-create@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeStatementIncomeCat();
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'income')
        ->set('createData.transactionCategoryId', (string) $cat->id)
        ->set('createData.description', 'Test session')
        ->set('createData.amount', '150.00')
        ->set('createData.transactionDate', '2026-06-15')
        ->call('saveTransaction')
        ->assertHasNoErrors();

    expect(Transaction::where('therapist_id', $profile->id)->where('amount', 150.00)->exists())->toBeTrue();
});

it('fails create validation with no amount', function (): void {
    $user = incomeStatementUser('is-no-amount@example.com');
    $cat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'income')
        ->set('createData.transactionCategoryId', (string) $cat->id)
        ->set('createData.amount', '')
        ->set('createData.transactionDate', '2026-06-15')
        ->call('saveTransaction')
        ->assertHasErrors(['createData.amount']);
});

// ── Add new category inline ───────────────────────────────────────────────────

it('creates a custom category and selects it', function (): void {
    $user    = incomeStatementUser('is-newcat@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'income')
        ->set('createData.newCategoryName', 'My Custom Fee')
        ->call('addNewCategoryInCreate')
        ->assertHasNoErrors();

    $cat = TransactionCategory::where('therapist_id', $profile->id)
        ->where('name', 'My Custom Fee')
        ->first();

    expect($cat)->not->toBeNull();
});

// ── Edit transaction ──────────────────────────────────────────────────────────

it('edits a transaction via submitEditTransactionFromClient', function (): void {
    $user    = incomeStatementUser('is-edit@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeStatementIncomeCat();
    $this->actingAs($user);

    $tx = Transaction::create([
        'therapist_id'            => $profile->id,
        'transaction_category_id' => $cat->id,
        'type'                    => 'income',
        'description'             => 'Original',
        'amount'                  => '100.00',
        'transaction_date'        => '2026-06-10',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('submitEditTransactionFromClient', $tx->id, [
            'type'                  => 'income',
            'transactionCategoryId' => (string) $cat->id,
            'description'           => 'Edited',
            'amount'                => '200.00',
            'transactionDate'       => '2026-06-12',
        ])
        ->assertHasNoErrors();

    $tx->refresh();
    expect($tx->description)->toBe('Edited')
        ->and((float) $tx->amount)->toBe(200.0);
});

// ── Delete transaction ────────────────────────────────────────────────────────

it('deletes a transaction', function (): void {
    $user    = incomeStatementUser('is-delete@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeStatementIncomeCat();
    $this->actingAs($user);

    $tx = Transaction::create([
        'therapist_id'            => $profile->id,
        'transaction_category_id' => $cat->id,
        'type'                    => 'income',
        'description'             => 'To delete',
        'amount'                  => '75.00',
        'transaction_date'        => '2026-06-05',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('openDeleteModal', $tx->id)
        ->call('deleteTransaction')
        ->assertHasNoErrors();

    expect(Transaction::find($tx->id))->toBeNull();
});

// ── Stat cards reflect seeded data ────────────────────────────────────────────

it('totals reflect transactions in the selected period only', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-period-filter@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeStatementIncomeCat();
    $expCat  = incomeStatementExpenseCat();
    $this->actingAs($user);

    // Current month
    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '1000.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $expCat->id,
        'type' => 'expense', 'amount' => '300.00', 'transaction_date' => '2026-06-05',
    ]);

    // Previous month — must NOT appear in monthly totals
    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '9999.00', 'transaction_date' => '2026-05-15',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly');

    $sd = $component->get('statementData');

    expect($sd['totalRevenue'])->toBe(1000.0)
        ->and($sd['totalExpenses'])->toBe(300.0)
        ->and($sd['netProfit'])->toBe(700.0);

    Carbon::setTestNow();
});

// ── Expense breakdown ─────────────────────────────────────────────────────────

it('expense breakdown contains seeded categories', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-breakdown@example.com');
    $profile = $user->therapistProfile;
    $expCat  = incomeStatementExpenseCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $expCat->id,
        'type' => 'expense', 'amount' => '400.00', 'transaction_date' => '2026-06-01',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly');

    $sd        = $component->get('statementData');
    $breakdown = $sd['expenseBreakdown'] ?? [];

    expect($breakdown)->not->toBeEmpty()
        ->and(collect($breakdown)->pluck('category')->contains('Rent'))->toBeTrue();

    Carbon::setTestNow();
});

// ── PDF export ────────────────────────────────────────────────────────────────

it('pdf export returns a download response', function (): void {
    $user = incomeStatementUser('is-pdf@example.com');
    $this->actingAs($user);

    $response = Livewire::test(IncomeStatement::class)
        ->call('exportPdf');

    // exportPdf returns a StreamedResponse — Livewire intercepts downloads
    // Verify no errors were thrown
    $response->assertHasNoErrors();
});

// ── Transaction table period filter ───────────────────────────────────────────

it('lists only transactions in the weekly period', function (): void {
    Carbon::setTestNow('2026-06-10'); // Wed — week is Jun 8–14

    $user    = incomeStatementUser('is-table-weekly@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '100.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '200.00', 'transaction_date' => '2026-06-01',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'weekly');

    expect($component->get('transactionCount'))->toBe(1)
        ->and($component->get('transactions')->count())->toBe(1);

    Carbon::setTestNow();
});

it('lists only transactions in the yearly period', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-table-yearly@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '100.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $profile->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '200.00', 'transaction_date' => '2025-12-31',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'yearly');

    expect($component->get('transactionCount'))->toBe(1);

    Carbon::setTestNow();
});

it('paginates transactions with cursor state', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-table-cursor@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    for ($i = 1; $i <= 25; $i++) {
        Transaction::create([
            'therapist_id'            => $profile->id,
            'transaction_category_id' => $incCat->id,
            'type'                    => 'income',
            'amount'                  => '10.00',
            'transaction_date'        => '2026-06-'.str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT),
        ]);
    }

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    $transactions = $component->get('transactions');
    $encodedNext  = $transactions->nextCursor()?->encode();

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

it('resets cursor when period changes', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-cursor-reset@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    for ($i = 1; $i <= 25; $i++) {
        Transaction::create([
            'therapist_id'            => $profile->id,
            'transaction_category_id' => $incCat->id,
            'type'                    => 'income',
            'amount'                  => '10.00',
            'transaction_date'        => '2026-06-'.str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT),
        ]);
    }

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly');

    $encodedNext = $component->get('transactions')->nextCursor()?->encode();
    $component->call('nextPage', $encodedNext)
        ->assertSet('currentPage', 2);

    $component->call('setPeriod', 'weekly')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    Carbon::setTestNow();
});
