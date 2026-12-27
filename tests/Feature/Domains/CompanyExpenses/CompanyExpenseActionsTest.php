<?php

declare(strict_types=1);

use App\Domains\CompanyExpenses\Actions\CreateCompanyExpenseAction;
use App\Domains\CompanyExpenses\Actions\CreateExpenseCategoryAction;
use App\Domains\CompanyExpenses\Actions\DeleteCompanyExpenseAction;
use App\Domains\CompanyExpenses\Actions\UpdateCompanyExpenseAction;
use App\Domains\CompanyExpenses\DTO\CompanyExpenseData;
use App\Domains\CompanyExpenses\DTO\ExpenseCategoryData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makeExpenseCategory(string $name = 'Hosting/Server'): ExpenseCategory
{
    return ExpenseCategory::query()->create([
        'name' => $name,
        'slug' => Str::slug($name),
        'is_active' => true,
    ]);
}

function makeCompanyExpenseData(ExpenseCategory $category): CompanyExpenseData
{
    return new CompanyExpenseData(
        expenseCategoryId: (int) $category->id,
        payee: 'Cloudflare',
        description: 'R2 storage',
        amount: 42.50,
        paidAt: '2026-09-01',
    );
}

it('creates a company expense in USD', function (): void {
    $admin = User::factory()->admin()->create();
    $category = makeExpenseCategory();

    $expense = app(CreateCompanyExpenseAction::class)->execute(
        makeCompanyExpenseData($category),
        (int) $admin->id,
    );

    expect($expense->payee)->toBe('Cloudflare')
        ->and($expense->amount)->toBe('42.50')
        ->and($expense->currency)->toBe('USD')
        ->and($expense->created_by)->toBe($admin->id);
});

it('updates a company expense', function (): void {
    $category = makeExpenseCategory();
    $expense = app(CreateCompanyExpenseAction::class)->execute(
        makeCompanyExpenseData($category),
        null,
    );

    $updated = app(UpdateCompanyExpenseAction::class)->execute(
        (int) $expense->id,
        new CompanyExpenseData(
            expenseCategoryId: (int) $category->id,
            payee: 'Twilio',
            description: 'SMS usage',
            amount: 99.00,
            paidAt: '2026-09-05',
        ),
    );

    expect($updated->payee)->toBe('Twilio')
        ->and($updated->amount)->toBe('99.00')
        ->and($updated->currency)->toBe('USD');
});

it('deletes a company expense', function (): void {
    $category = makeExpenseCategory();
    $expense = app(CreateCompanyExpenseAction::class)->execute(
        makeCompanyExpenseData($category),
        null,
    );

    app(DeleteCompanyExpenseAction::class)->execute((int) $expense->id);

    expect(CompanyExpense::query()->find($expense->id))->toBeNull();
});

it('creates an expense category with a unique slug', function (): void {
    $category = app(CreateExpenseCategoryAction::class)->execute(
        new ExpenseCategoryData(name: 'Custom SaaS'),
    );

    expect($category->slug)->toBe('custom-saas')
        ->and($category->is_active)->toBeTrue();
});

it('denies non-admin users via company expense policy', function (): void {
    $therapist = User::factory()->create();
    $expense = new CompanyExpense;

    expect(Gate::forUser($therapist)->allows('viewAny', CompanyExpense::class))->toBeFalse()
        ->and(Gate::forUser($therapist)->allows('create', CompanyExpense::class))->toBeFalse()
        ->and(Gate::forUser($therapist)->allows('update', $expense))->toBeFalse()
        ->and(Gate::forUser($therapist)->allows('delete', $expense))->toBeFalse();
});

it('allows admin users via company expense policy', function (): void {
    $admin = User::factory()->admin()->create();
    $expense = new CompanyExpense;

    expect(Gate::forUser($admin)->allows('viewAny', CompanyExpense::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', CompanyExpense::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $expense))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $expense))->toBeTrue();
});

it('denies non-admin users via expense category policy', function (): void {
    $therapist = User::factory()->create();
    $category = new ExpenseCategory;

    expect(Gate::forUser($therapist)->allows('viewAny', ExpenseCategory::class))->toBeFalse()
        ->and(Gate::forUser($therapist)->allows('create', ExpenseCategory::class))->toBeFalse()
        ->and(Gate::forUser($therapist)->allows('update', $category))->toBeFalse();
});
