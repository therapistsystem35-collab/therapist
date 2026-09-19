<?php

declare(strict_types=1);

use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\IncomeStatementTransactionsTable;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function incomeStatementUser(string $email = 'is-test@example.com'): User
{
    $user = User::factory()->therapist()->create([
        'email' => $email,
        'password' => Hash::make('password'),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function seedSystemCats(): void
{
    (new TransactionCategorySeeder)->run();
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

it('mounts the transactions island and keeps createData off the page', function (): void {
    $user = incomeStatementUser('is-tx-nesting@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->assertSeeLivewire(IncomeStatementTransactionsTable::class);

    expect(fn () => Livewire::test(IncomeStatement::class)->set('createData.amount', '25'))
        ->toThrow(PublicPropertyNotFoundException::class);
});

it('switches to weekly period', function (): void {
    $user = incomeStatementUser('is-weekly@example.com');
    $this->actingAs($user);

    Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'weekly')
        ->assertSet('period', 'weekly');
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

it('creates a custom category via saveCategoryForm and dispatches finance-categories-changed', function (): void {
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
});

it('totals reflect transactions in the selected period only', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementUser('is-period-filter@example.com');
    $incCat = incomeStatementIncomeCat();
    $expCat = incomeStatementExpenseCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $incCat->id,
        'type' => 'income', 'amount' => '1000.00', 'transaction_date' => '2026-06-10',
    ]);
    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $expCat->id,
        'type' => 'expense', 'amount' => '300.00', 'transaction_date' => '2026-06-05',
    ]);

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

it('expense breakdown contains seeded categories', function (): void {
    Carbon::setTestNow('2026-06-15');

    $user = incomeStatementUser('is-breakdown@example.com');
    $expCat = incomeStatementExpenseCat();
    $this->actingAs($user);

    Transaction::create([
        'therapist_id' => $user->id, 'transaction_category_id' => $expCat->id,
        'type' => 'expense', 'amount' => '400.00', 'transaction_date' => '2026-06-01',
    ]);

    $component = Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly');

    $sd = $component->get('statementData');
    $breakdown = $sd['expenseBreakdown'] ?? [];

    expect($breakdown)->not->toBeEmpty()
        ->and(collect($breakdown)->pluck('category')->contains('Rent'))->toBeTrue();

    Carbon::setTestNow();
});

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

it('saveCategoryForm renames custom category and dispatches finance-categories-changed', function (): void {
    $user = incomeStatementUser('manage-rename@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type' => 'expense',
        'name' => 'Old Label',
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
});

it('delete custom category dispatches finance-categories-changed with deleted id', function (): void {
    $user = incomeStatementUser('manage-delete@example.com');
    $profile = $user->therapistProfile;
    $this->actingAs($user);

    $custom = TransactionCategory::create([
        'therapist_id' => $profile->user_id,
        'type' => 'expense',
        'name' => 'Disposable',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('openDeleteCategoryModal', $custom->id, 'Disposable')
        ->call('deleteCustomCategory')
        ->assertHasNoErrors()
        ->assertDispatched('finance-categories-changed')
        ->assertDispatched('close-category-delete-modal');

    expect(TransactionCategory::find($custom->id))->toBeNull();
});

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
        'therapist_id' => $user->id,
        'transaction_category_id' => $incCat->id,
        'type' => 'income',
        'amount' => '100.00',
        'transaction_date' => '2026-06-10',
    ]);

    Livewire::test(IncomeStatement::class)
        ->call('setPeriod', 'monthly')
        ->call('setDisplayCurrency', 'LBP')
        ->assertSet('displayCurrency', 'LBP')
        ->assertSee('9,000,000 L.L');

    Carbon::setTestNow();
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
        ->call('deleteCustomCategory', $cat->id)
        ->assertForbidden();
});
