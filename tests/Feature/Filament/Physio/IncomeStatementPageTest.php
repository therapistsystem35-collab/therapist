<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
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

it('applies custom date range only after Apply', function (): void {
    $user = incomeStatementUser('is-custom@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-03-31')
        ->call('applyFilters')
        ->assertSet('dateFrom', '2026-01-01')
        ->assertSet('dateTo', '2026-03-31');
});

it('rejects an incomplete income statement date range and clears lying inputs', function (): void {
    $user = incomeStatementUser('is-incomplete@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '')
        ->call('applyFilters')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertNotified();
});

it('clears custom date range', function (): void {
    $user = incomeStatementUser('is-clear@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-03-31')
        ->call('applyFilters')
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

    expect(Transaction::where('therapist_id', $user->id)->where('amount', 150.00)->exists())->toBeTrue();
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

// ── Category table CRUD ───────────────────────────────────────────────────────

it('creates a custom category via saveCategoryForm and selects it in Quick Entry', function (): void {
    $user = incomeStatementUser('is-newcat@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('categoryFormData.name', 'My Custom Fee')
        ->set('categoryFormData.type', 'income')
        ->call('saveCategoryForm')
        ->assertHasNoErrors()
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-form-modal');

    $cat = TransactionCategory::where('therapist_id', $user->id)
        ->where('name', 'My Custom Fee')
        ->first();

    expect($cat)->not->toBeNull()
        ->and($cat->type)->toBe(TransactionType::Income);

    $createCategories = Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'income')
        ->viewData('createCategories');

    expect(collect($createCategories)->pluck('name')->contains('My Custom Fee'))->toBeTrue();
});

// ── Category dropdown type filtering ────────────────────────────────────────

it('quick entry category dropdown only shows income categories when type is income', function (): void {
    $user    = incomeStatementUser('is-cat-income@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type'         => 'expense',
        'name'         => 'Private Expense Cat',
    ]);

    $categories = Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'income')
        ->viewData('createCategories');

    $names = array_column($categories, 'name');

    expect($names)->toContain('Session Fees')
        ->and($names)->not->toContain('Rent')
        ->and($names)->not->toContain('Private Expense Cat');
});

it('quick entry category dropdown only shows expense categories when type is expense', function (): void {
    $user    = incomeStatementUser('is-cat-expense@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type'         => 'income',
        'name'         => 'Private Income Cat',
    ]);

    $categories = Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'expense')
        ->viewData('createCategories');

    $names = array_column($categories, 'name');

    expect($names)->toContain('Rent')
        ->and($names)->not->toContain('Session Fees')
        ->and($names)->not->toContain('Private Income Cat');
});

it('switching type immediately refilters the category dropdown', function (): void {
    $user = incomeStatementUser('is-cat-switch@example.com');
    $this->actingAs($user);

    $component = Livewire::test(IncomeStatement::class)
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
    $userA    = incomeStatementUser('is-cat-owner-a@example.com');
    $userB    = incomeStatementUser('is-cat-owner-b@example.com');
    $profileA = $userA->therapistProfile;

    TransactionCategory::create([
        'therapist_id' => $profileA->user_id,
        'type'         => 'income',
        'name'         => 'Therapist A Only Fee',
    ]);

    $this->actingAs($userB);

    $categories = Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'income')
        ->viewData('createCategories');

    expect(array_column($categories, 'name'))->not->toContain('Therapist A Only Fee');
});

// ── Edit transaction ──────────────────────────────────────────────────────────

it('edits a transaction via submitEditTransactionFromClient', function (): void {
    $user    = incomeStatementUser('is-edit@example.com');
    $profile = $user->therapistProfile;
    $cat     = incomeStatementIncomeCat();
    $this->actingAs($user);

    $tx = Transaction::create([
        'therapist_id'            => $user->id,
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
        'therapist_id'            => $user->id,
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
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '1000.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $expCat->id,
        'type' => 'expense', 'amount' => '300.00', 'transaction_date' => '2026-06-05',
    ]);

    // Previous month — must NOT appear in monthly totals
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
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
        'therapist_id' => $user->id, 'transaction_category_id' => $expCat->id,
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

it('expense breakdown rolls long tail into Other on the page', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-breakdown-other@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $amounts = [
        'Rent'          => 500.0,
        'Supplies'      => 400.0,
        'Utilities'     => 300.0,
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
            'therapist_id'            => $user->id,
            'transaction_category_id' => $cat->id,
            'type'                    => 'expense',
            'amount'                  => $amount,
            'transaction_date'        => '2026-06-10',
        ]);
    }

    $breakdown = collect(
        Livewire::test(IncomeStatement::class)
            ->call('setPeriod', 'monthly')
            ->get('statementData')['expenseBreakdown'] ?? [],
    );

    expect($breakdown)->toHaveCount(5)
        ->and($breakdown->last()['category'])->toBe('Other')
        ->and($breakdown->last()['total'])->toBe(150.0);

    Carbon::setTestNow();
});

it('expense breakdown omits Other when four or fewer categories have spend', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-breakdown-no-other@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    foreach (['Rent' => 500.0, 'Supplies' => 300.0] as $name => $amount) {
        $cat = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('name', $name)
            ->firstOrFail();

        Transaction::create([
            'therapist_id'            => $user->id,
            'transaction_category_id' => $cat->id,
            'type'                    => 'expense',
            'amount'                  => $amount,
            'transaction_date'        => '2026-06-10',
        ]);
    }

    $breakdown = collect(
        Livewire::test(IncomeStatement::class)
            ->call('setPeriod', 'monthly')
            ->get('statementData')['expenseBreakdown'] ?? [],
    );

    expect($breakdown->pluck('category')->contains('Other'))->toBeFalse();

    Carbon::setTestNow();
});

// ── Quick Entry re-render isolation ───────────────────────────────────────────

it('keeps chart canvas elements present when Quick Entry type changes', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-no-flash@example.com');
    $profile = $user->therapistProfile;
    $incCat  = incomeStatementIncomeCat();
    $expCat  = incomeStatementExpenseCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id'            => $user->id,
        'transaction_category_id' => $incCat->id,
        'type'                    => 'income',
        'amount'                  => '200.00',
        'transaction_date'        => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id'            => $user->id,
        'transaction_category_id' => $expCat->id,
        'type'                    => 'expense',
        'amount'                  => '100.00',
        'transaction_date'        => '2026-06-12',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly')
        ->assertSeeHtml('id="is-chart-series"', false)
        ->assertSeeHtml('id="is-chart-donut"', false)
        ->assertSeeHtml('wire:ignore', false);

    $component
        ->set('createData.type', 'expense')
        ->assertSeeHtml('id="is-chart-series"', false)
        ->assertSeeHtml('id="is-chart-donut"', false);

    $component
        ->set('createData.transactionCategoryId', (string) $expCat->id)
        ->assertSeeHtml('id="is-chart-series"', false)
        ->assertSeeHtml('id="is-chart-donut"', false);

    Carbon::setTestNow();
});

// ── PDF export ────────────────────────────────────────────────────────────────

it('queues income statement pdf export via the export route', function (): void {
    Queue::fake();

    $user = incomeStatementUser('is-pdf@example.com');
    $this->actingAs($user);

    $this->post('/physio-dashboard/exports/income-statement', [
        'period' => 'monthly',
        'currency' => 'USD',
    ])
        ->assertRedirect();

    Queue::assertPushed(GeneratePhysioExportJob::class);
});

// ── Page-level period (stats/charts — not the transactions table) ─────────────

it('lists only transactions in the weekly period', function (): void {
    Carbon::setTestNow('2026-06-10'); // Wed — week is Jun 8–14

    $user    = incomeStatementUser('is-table-weekly@example.com');
    $incCat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '100.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '200.00', 'transaction_date' => '2026-06-01',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'weekly');

    // Page-level weekly drives stats only; table defaults to monthly independently.
    expect((float) $component->get('statementData')['totalRevenue'])->toBe(100.0)
        ->and($component->get('period'))->toBe('weekly')
        ->and($component->get('transactionsFilter'))->toBe('monthly')
        ->and($component->get('transactionCount'))->toBe(2);

    Carbon::setTestNow();
});

it('lists only transactions in the yearly period', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user    = incomeStatementUser('is-table-yearly@example.com');
    $incCat  = incomeStatementIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '100.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '200.00', 'transaction_date' => '2025-12-31',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'yearly');

    expect((float) $component->get('statementData')['totalRevenue'])->toBe(100.0)
        ->and($component->get('period'))->toBe('yearly');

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
            'therapist_id'            => $user->id,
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
            'therapist_id'            => $user->id,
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

// ── Manage custom categories (table section) ────────────────────────────────────

it('category table lists system read-only and own custom categories for filtered type', function (): void {
    $userA    = incomeStatementUser('manage-a@example.com');
    $userB    = incomeStatementUser('manage-b@example.com');
    $profileA = $userA->therapistProfile;
    $this->actingAs($userA);

    TransactionCategory::create([
        'therapist_id' => $profileA->user_id,
        'type'         => 'expense',
        'name'         => 'Therapist A Custom',
    ]);
    TransactionCategory::create([
        'therapist_id' => $userB->id,
        'type'         => 'expense',
        'name'         => 'Therapist B Custom',
    ]);
    TransactionCategory::create([
        'therapist_id' => $profileA->user_id,
        'type'         => 'income',
        'name'         => 'Income Only Custom',
    ]);

    $rows = Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense')
        ->get('categoryRows');

    $names      = collect($rows)->pluck('name');
    $systemRent = collect($rows)->firstWhere('name', 'Rent');
    $ownCustom  = collect($rows)->firstWhere('name', 'Therapist A Custom');

    expect($names->contains('Rent'))->toBeTrue()
        ->and($systemRent['isSystem'])->toBeTrue()
        ->and($ownCustom)->not->toBeNull()
        ->and($ownCustom['isSystem'])->toBeFalse()
        ->and($names->contains('Therapist B Custom'))->toBeFalse()
        ->and($names->contains('Income Only Custom'))->toBeFalse();
});

it('saveCategoryForm renames custom category and refreshes Quick Entry options', function (): void {
    $user    = incomeStatementUser('manage-rename@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type'         => 'expense',
        'name'         => 'Old Label',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense')
        ->call('loadCategoryFormForEdit', $custom->id)
        ->set('categoryFormData.name', 'New Label')
        ->call('saveCategoryForm')
        ->assertHasNoErrors()
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-form-modal');

    expect(TransactionCategory::find($custom->id)?->name)->toBe('New Label');

    $createCategories = Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'expense')
        ->viewData('createCategories');

    expect(collect($createCategories)->pluck('name')->contains('New Label'))->toBeTrue()
        ->and(collect($createCategories)->pluck('name')->contains('Old Label'))->toBeFalse();
});

it('delete custom category clears Quick Entry selection and dispatches finance-categories-changed', function (): void {
    $user    = incomeStatementUser('manage-delete@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type'         => 'expense',
        'name'         => 'Disposable',
    ]);

    Livewire::test(IncomeStatement::class)
        ->set('createData.type', 'expense')
        ->set('createData.transactionCategoryId', (string) $custom->id)
        ->call('openDeleteCategoryModal', $custom->id, 'Disposable')
        ->call('deleteCustomCategory')
        ->assertHasNoErrors()
        ->assertSet('createData.transactionCategoryId', '')
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-delete-modal');

    expect(TransactionCategory::find($custom->id))->toBeNull();
});

it('delete custom category leaves category when it has transactions', function (): void {
    $user    = incomeStatementUser('manage-blocked@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type'         => 'expense',
        'name'         => 'In Use',
    ]);

    Transaction::create([
        'therapist_id'            => $user->id,
        'transaction_category_id' => $custom->id,
        'type'                    => 'expense',
        'amount'                  => '10.00',
        'transaction_date'        => '2026-06-10',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense')
        ->call('openDeleteCategoryModal', $custom->id, 'In Use')
        ->call('deleteCustomCategory')
        ->assertHasNoErrors()
        ->assertNotDispatched('close-category-delete-modal');

    expect(TransactionCategory::find($custom->id))->not->toBeNull();
});

it('categories section is present and Quick Entry has no inline category add', function (): void {
    $user = incomeStatementUser('manage-ui@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->assertSee('Categories')
        ->assertSee('Add category')
        ->assertSeeHtml('is-categories-card', false)
        ->assertDontSeeHtml('openManageCategories', false)
        ->assertDontSee('+ Add new category')
        ->assertDontSeeHtml('manage-categories-modal', false);
});

it('collapses locked categories beyond the preview count behind a Show all toggle', function (): void {
    $user = incomeStatementUser('manage-collapse@example.com');
    $this->actingAs($user);

    $previewCount = IncomeStatement::lockedCategoryPreviewCount();
    $systemCount  = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('type', 'expense')
        ->count();
    $overflowCount = max(0, $systemCount - $previewCount);

    expect($overflowCount)->toBeGreaterThan(0);

    $overflowNames = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('type', 'expense')
        ->orderBy('name')
        ->skip($previewCount)
        ->take($overflowCount)
        ->pluck('name');

    $component = Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense');

    $html = $component->html();

    expect($html)
        ->toContain('Show all ('.$overflowCount.' more)')
        ->toContain('Show less')
        ->toContain('showAllLockedCategories.expense')
        ->toContain('is-categories-table__row--locked-overflow');

    foreach ($overflowNames as $name) {
        $component->assertSee((string) $name);
    }
});

it('keeps custom categories visible and outside the locked-category collapse', function (): void {
    $user    = incomeStatementUser('manage-custom-visible@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type'         => 'expense',
        'name'         => 'Always Visible Custom Fee',
    ]);

    $html = Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense')
        ->html();

    expect($html)->toContain('Always Visible Custom Fee');

    // Custom row must not carry the overflow x-show / locked-overflow class.
    expect(preg_match(
        '/wire:key="is-category-row-'.$custom->id.'"[^>]*class="[^"]*locked-overflow/',
        $html,
    ))->toBe(0);

    expect(preg_match(
        '/wire:key="is-category-row-'.$custom->id.'"[^>]*x-show=/',
        $html,
    ))->toBe(0);

    $rows = Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense')
        ->get('categoryRows');

    expect($rows[0]['name'])->toBe('Always Visible Custom Fee')
        ->and($rows[0]['isSystem'])->toBeFalse();
});

it('uses independent Show all keys per Income and Expense tab', function (): void {
    $user = incomeStatementUser('manage-toggle-keys@example.com');
    $this->actingAs($user);

    foreach (['income', 'expense'] as $type) {
        $systemCount = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('type', $type)
            ->count();

        for ($i = $systemCount; $i <= IncomeStatement::lockedCategoryPreviewCount(); $i++) {
            TransactionCategory::query()->create([
                'therapist_id' => null,
                'type'         => $type,
                'name'         => 'Overflow '.ucfirst($type).' '.$i,
            ]);
        }
    }

    $incomeHtml = Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'income')
        ->html();

    $expenseHtml = Livewire::test(IncomeStatement::class)
        ->call('setCategoryFilterType', 'expense')
        ->html();

    expect($incomeHtml)
        ->toContain('showAllLockedCategories.income')
        ->not->toContain('showAllLockedCategories.expense');

    expect($expenseHtml)
        ->toContain('showAllLockedCategories.expense')
        ->not->toContain('showAllLockedCategories.income');
});

// ── Display currency toggle ─────────────────────────────────────────────────────

it('mount initializes display currency from therapist profile', function (): void {
    $user = incomeStatementUser('is-currency-mount@example.com');
    $user->therapistProfile->update(['currency' => 'LBP', 'lbp_rate' => 89500]);
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->assertSet('displayCurrency', 'LBP')
        ->assertSet('currencySymbol', 'L.L');
});

it('setDisplayCurrency updates formatted output to LBP immediately', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementUser('is-currency-display@example.com');
    $user->therapistProfile->update(['currency' => 'USD', 'lbp_rate' => 90000]);
    $this->actingAs($user);

    $incCat = incomeStatementIncomeCat();
    Transaction::create([
        'therapist_id'            => $user->id,
        'transaction_category_id' => $incCat->id,
        'type'                    => 'income',
        'amount'                  => '100.00',
        'transaction_date'        => '2026-06-10',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly')
        ->call('setDisplayCurrency', 'LBP')
        ->assertSet('displayCurrency', 'LBP')
        ->assertSee('9,000,000 L.L');

    Carbon::setTestNow();
});

it('persistDisplayCurrency saves display preference to therapist profile', function (): void {
    $user = incomeStatementUser('is-currency-persist@example.com');
    $user->therapistProfile->update(['currency' => 'USD', 'lbp_rate' => 90000]);
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->call('setDisplayCurrency', 'LBP')
        ->call('persistDisplayCurrency')
        ->assertHasNoErrors()
        ->assertNotified();

    expect($user->therapistProfile->fresh()->currency)->toBe('LBP');
});

it('shows display currency toggle in the income statement toolbar', function (): void {
    $user = incomeStatementUser('is-currency-ui@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->assertSee('Display')
        ->assertSeeHtml('is-currency-pills', false)
        ->assertSee('USD ($)')
        ->assertSee('LBP (L.L.)');
});

// ── Transactions table standalone filter ──────────────────────────────────────

it('table filter daily / weekly / monthly / all / custom scopes rows independently', function (): void {
    Carbon::setTestNow('2026-06-10'); // Wed — week Jun 8–14; month June

    $user = incomeStatementUser('is-tx-filter-options@example.com');
    $incCat = incomeStatementIncomeCat();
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

    $component = Livewire::test(IncomeStatement::class);

    $component->call('setTransactionsFilter', 'daily');
    expect($component->get('transactionCount'))->toBe(1);

    $component->call('setTransactionsFilter', 'weekly');
    expect($component->get('transactionCount'))->toBe(1);

    $component->call('setTransactionsFilter', 'monthly');
    expect($component->get('transactionCount'))->toBe(2);

    $component->call('setTransactionsFilter', 'all');
    expect($component->get('transactionCount'))->toBe(3);

    $component
        ->set('transactionsFilterFrom', '2026-06-01')
        ->set('transactionsFilterTo', '2026-06-01')
        ->call('applyTransactionsCustomRange')
        ->assertSet('transactionsFilter', 'custom');
    expect($component->get('transactionCount'))->toBe(1);

    Carbon::setTestNow();
});

it('page-level period does not change table filter results', function (): void {
    Carbon::setTestNow('2026-06-10');

    $user = incomeStatementUser('is-tx-indep-page@example.com');
    $incCat = incomeStatementIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '10.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '20.00', 'transaction_date' => '2026-06-01',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setTransactionsFilter', 'weekly')
        ->assertSet('transactionCount', 1)
        ->call('setPeriod', 'monthly');

    expect($component->get('transactionsFilter'))->toBe('weekly')
        ->and($component->get('transactionCount'))->toBe(1)
        ->and($component->get('period'))->toBe('monthly')
        ->and((float) $component->get('statementData')['totalRevenue'])->toBe(30.0);

    Carbon::setTestNow();
});

it('table filter does not change stat card totals', function (): void {
    Carbon::setTestNow('2026-06-10');

    $user = incomeStatementUser('is-tx-indep-stats@example.com');
    $incCat = incomeStatementIncomeCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '10.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '20.00', 'transaction_date' => '2026-06-01',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly');

    $revenueBefore = (float) $component->get('statementData')['totalRevenue'];
    $expensesBefore = (float) $component->get('statementData')['totalExpenses'];
    $netBefore = (float) $component->get('statementData')['netProfit'];

    $component->call('setTransactionsFilter', 'daily');

    expect($component->get('transactionCount'))->toBe(1)
        ->and((float) $component->get('statementData')['totalRevenue'])->toBe($revenueBefore)
        ->and((float) $component->get('statementData')['totalExpenses'])->toBe($expensesBefore)
        ->and((float) $component->get('statementData')['netProfit'])->toBe($netBefore)
        ->and($revenueBefore)->toBe(30.0);

    Carbon::setTestNow();
});

it('changing transactions filter resets cursor pagination', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementUser('is-tx-filter-cursor@example.com');
    $incCat = incomeStatementIncomeCat();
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

    $component = Livewire::test(IncomeStatement::class)
        ->call('setTransactionsFilter', 'monthly');

    $encodedNext = $component->get('transactions')->nextCursor()?->encode();
    expect($encodedNext)->not->toBeNull();

    $component
        ->call('nextPage', $encodedNext)
        ->assertSet('currentPage', 2)
        ->call('setTransactionsFilter', 'all')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    Carbon::setTestNow();
});

it('all filter returns unbounded rows and still paginates', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementUser('is-tx-filter-all@example.com');
    $incCat = incomeStatementIncomeCat();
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

    $component = Livewire::test(IncomeStatement::class)
        ->call('setTransactionsFilter', 'all');

    expect($component->get('transactionCount'))->toBe(22)
        ->and($component->get('transactions')->count())->toBe(20)
        ->and($component->get('transactions')->hasMorePages())->toBeTrue();

    $encodedNext = $component->get('transactions')->nextCursor()?->encode();
    $component->call('nextPage', $encodedNext);

    expect($component->get('transactions')->count())->toBe(2);

    Carbon::setTestNow();
});

it('rejects incomplete and reversed transactions custom ranges', function (): void {
    $user = incomeStatementUser('is-tx-filter-validate@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->set('transactionsFilterFrom', '2026-01-01')
        ->set('transactionsFilterTo', null)
        ->call('applyTransactionsCustomRange')
        ->assertSet('transactionsFilterFrom', null)
        ->assertSet('transactionsFilterTo', null)
        ->assertNotified();

    Livewire::test(IncomeStatement::class)
        ->set('transactionsFilterFrom', '2026-06-10')
        ->set('transactionsFilterTo', '2026-06-01')
        ->call('applyTransactionsCustomRange')
        ->assertSet('transactionsFilterFrom', null)
        ->assertSet('transactionsFilterTo', null)
        ->assertNotified();
});

it('forbids editing another therapist transaction via submitEditTransactionFromClient', function (): void {
    $owner = incomeStatementUser('owner-tx-auth@example.com');
    $intruder = incomeStatementUser('intruder-tx-auth@example.com');
    $cat = incomeStatementIncomeCat();

    $tx = Transaction::create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $cat->id,
        'type' => 'income',
        'description' => 'Owner tx',
        'amount' => '100.00',
        'transaction_date' => '2026-06-10',
    ]);

    $this->actingAs($intruder);

    Livewire::test(IncomeStatement::class)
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
    $owner = incomeStatementUser('owner-del-auth@example.com');
    $intruder = incomeStatementUser('intruder-del-auth@example.com');
    $cat = incomeStatementIncomeCat();

    $tx = Transaction::create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $cat->id,
        'type' => 'income',
        'description' => 'Owner tx',
        'amount' => '100.00',
        'transaction_date' => '2026-06-10',
    ]);

    $this->actingAs($intruder);

    Livewire::test(IncomeStatement::class)
        ->call('openDeleteModal', $tx->id)
        ->call('deleteTransaction')
        ->assertForbidden();
});

it('forbids updating another therapist custom category via saveCategoryForm', function (): void {
    $owner = incomeStatementUser('owner-cat-upd@example.com');
    $intruder = incomeStatementUser('intruder-cat-upd@example.com');

    $cat = TransactionCategory::create([
        'therapist_id' => $owner->id,
        'type' => 'expense',
        'name' => 'Owner Category',
    ]);

    $this->actingAs($intruder);

    Livewire::test(IncomeStatement::class)
        ->set('categoryFormData', [
            'id' => $cat->id,
            'name' => 'Renamed By Intruder',
            'type' => 'expense',
        ])
        ->call('saveCategoryForm')
        ->assertForbidden();
});

it('forbids deleting another therapist custom category via deleteCustomCategory', function (): void {
    $owner = incomeStatementUser('owner-cat-del@example.com');
    $intruder = incomeStatementUser('intruder-cat-del@example.com');

    $cat = TransactionCategory::create([
        'therapist_id' => $owner->id,
        'type' => 'expense',
        'name' => 'Owner Category To Delete',
    ]);

    $this->actingAs($intruder);

    Livewire::test(IncomeStatement::class)
        ->call('deleteCustomCategory', app(\App\Domains\Finance\Actions\DeleteCustomCategoryAction::class), $cat->id)
        ->assertForbidden();
});

