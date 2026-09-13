<?php

declare(strict_types=1);

use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\CompanyExpenses;
use Livewire\Livewire;

function seedExpenseCategory(string $name = 'Hosting/Server'): ExpenseCategory
{
    return ExpenseCategory::query()->create([
        'name' => $name,
        'slug' => \Illuminate\Support\Str::slug($name),
        'is_active' => true,
    ]);
}

it('renders the company expenses page for admins', function (): void {
    $admin = User::factory()->admin()->create();
    $category = seedExpenseCategory();
    $this->actingAs($admin);

    app(\App\Domains\CompanyExpenses\Actions\CreateCompanyExpenseAction::class)->execute(
        new \App\Domains\CompanyExpenses\DTO\CompanyExpenseData(
            expenseCategoryId: (int) $category->id,
            payee: 'Cloudflare',
            description: 'CDN',
            amount: 25.00,
            paidAt: '2026-09-01',
        ),
        (int) $admin->id,
    );

    Livewire::test(CompanyExpenses::class)
        ->assertSuccessful()
        ->assertSee('Record expense')
        ->assertSee('Cloudflare')
        ->assertSee('Hosting/Server')
        ->assertDontSee('wire:model="createReceiptFile"', false)
        ->assertDontSee('wire:model="createData.is_recurring"', false)
        ->assertDontSee('wire:model.blur="createData.currency"', false);
});

it('returns the company expenses page over HTTP', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/company-expenses')
        ->assertOk()
        ->assertSee('Record expense', false);
});

it('forbids non-admin users from the company expenses page', function (): void {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(CompanyExpenses::class)->assertForbidden();
});

it('creates an expense from the page form in USD', function (): void {
    $admin = User::factory()->admin()->create();
    $category = seedExpenseCategory();
    $this->actingAs($admin);

    Livewire::test(CompanyExpenses::class)
        ->set('createData.expense_category_id', (string) $category->id)
        ->set('createData.payee', 'Twilio')
        ->set('createData.description', 'SMS')
        ->set('createData.amount', '15.50')
        ->set('createData.paid_at', '2026-09-10')
        ->call('createExpense')
        ->assertHasNoErrors()
        ->assertDispatched('close-create-expense-modal');

    $expense = CompanyExpense::query()->where('payee', 'Twilio')->first();

    expect($expense)->not->toBeNull()
        ->and($expense?->currency)->toBe('USD')
        ->and($expense?->amount)->toBe('15.50')
        ->and($expense?->created_by)->toBe($admin->id);
});

it('updates an expense from the alpine draft submit path', function (): void {
    $admin = User::factory()->admin()->create();
    $category = seedExpenseCategory();
    $expense = app(\App\Domains\CompanyExpenses\Actions\CreateCompanyExpenseAction::class)->execute(
        new \App\Domains\CompanyExpenses\DTO\CompanyExpenseData(
            expenseCategoryId: (int) $category->id,
            payee: 'Before Edit',
            description: null,
            amount: 10.00,
            paidAt: '2026-09-01',
        ),
        (int) $admin->id,
    );
    $this->actingAs($admin);

    Livewire::test(CompanyExpenses::class)
        ->call('submitEditExpenseFromClient', (int) $expense->id, [
            'expense_category_id' => (string) $category->id,
            'payee' => 'After Edit',
            'description' => 'Updated',
            'amount' => '20.00',
            'paid_at' => '2026-09-02',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-expense-modal');

    $expense->refresh();

    expect($expense->payee)->toBe('After Edit')
        ->and($expense->amount)->toBe('20.00')
        ->and($expense->currency)->toBe('USD');
});

it('deletes an expense from the page', function (): void {
    $admin = User::factory()->admin()->create();
    $category = seedExpenseCategory();
    $expense = app(\App\Domains\CompanyExpenses\Actions\CreateCompanyExpenseAction::class)->execute(
        new \App\Domains\CompanyExpenses\DTO\CompanyExpenseData(
            expenseCategoryId: (int) $category->id,
            payee: 'Delete Me',
            description: null,
            amount: 5.00,
            paidAt: '2026-09-01',
        ),
        null,
    );
    $this->actingAs($admin);

    Livewire::test(CompanyExpenses::class)
        ->call('confirmDeleteExpense', (int) $expense->id)
        ->assertDispatched('close-delete-expense-modal');

    expect(CompanyExpense::query()->find($expense->id))->toBeNull();
});

it('creates and deactivates a category from the page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CompanyExpenses::class)
        ->set('categoryCreateData.name', 'New Category')
        ->call('createCategory')
        ->assertHasNoErrors();

    $category = ExpenseCategory::query()->where('slug', 'new-category')->first();

    expect($category)->not->toBeNull()
        ->and($category?->is_active)->toBeTrue();

    Livewire::test(CompanyExpenses::class)
        ->call('deactivateCategory', (int) $category->id);

    expect($category?->fresh()?->is_active)->toBeFalse();
});

it('filters expenses by category and paid date range', function (): void {
    $admin = User::factory()->admin()->create();
    $hosting = seedExpenseCategory('Hosting/Server');
    $twilio = seedExpenseCategory('Twilio');
    $action = app(\App\Domains\CompanyExpenses\Actions\CreateCompanyExpenseAction::class);
    $action->execute(
        new \App\Domains\CompanyExpenses\DTO\CompanyExpenseData(
            expenseCategoryId: (int) $hosting->id,
            payee: 'Host Payee',
            description: null,
            amount: 10.00,
            paidAt: now()->subDays(2)->toDateString(),
        ),
        null,
    );
    $action->execute(
        new \App\Domains\CompanyExpenses\DTO\CompanyExpenseData(
            expenseCategoryId: (int) $twilio->id,
            payee: 'Twilio Payee',
            description: null,
            amount: 20.00,
            paidAt: now()->subDays(40)->toDateString(),
        ),
        null,
    );
    $this->actingAs($admin);

    Livewire::test(CompanyExpenses::class)
        ->set('draftCategoryFilter', (string) $hosting->id)
        ->set('draftDatePreset', 'last_7')
        ->call('applyFilters')
        ->assertSee('Host Payee')
        ->assertDontSee('Twilio Payee');
});
