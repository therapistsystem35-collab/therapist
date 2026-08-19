<?php

declare(strict_types=1);

use App\Domains\Finance\Actions\CreateCustomCategoryAction;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function catTherapist(string $email = 'cat-test@example.com'): TherapistProfile
{
    $user = User::factory()->therapist()->create(['email' => $email]);

    return TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
}

beforeEach(function (): void {
    (new TransactionCategorySeeder())->run();
});

it('system-default categories are visible to any therapist', function (): void {
    $profile = catTherapist('visible-to-all@example.com');
    $service = app(ITransactionCategoryService::class);

    $incomeCategories = $service->listForTherapist($profile->user_id, TransactionType::Income);

    expect($incomeCategories)->not->toBeEmpty();
    expect($incomeCategories->pluck('name')->contains('Session Fees'))->toBeTrue();
});

it('findSystemCategory returns seeded Session Fees income category', function (): void {
    $service = app(ITransactionCategoryService::class);

    $category = $service->findSystemCategory('Session Fees', TransactionType::Income);

    expect($category)->toBeInstanceOf(TransactionCategory::class)
        ->and($category->name)->toBe('Session Fees')
        ->and($category->type)->toBe(TransactionType::Income)
        ->and($category->therapist_id)->toBeNull();
});

it('findSystemCategory returns null for a nonexistent name', function (): void {
    $service = app(ITransactionCategoryService::class);

    expect($service->findSystemCategory('Not A Real Category', TransactionType::Income))->toBeNull();
});

it('findSystemCategory ignores therapist-owned custom categories with the same name', function (): void {
    $profile = catTherapist('custom-session-fees@example.com');
    $service = app(ITransactionCategoryService::class);

    $custom = $service->createCustomCategory('Session Fees', TransactionType::Income, $profile->user_id);

    $found = $service->findSystemCategory('Session Fees', TransactionType::Income);

    expect($found)->toBeInstanceOf(TransactionCategory::class)
        ->and($found->therapist_id)->toBeNull()
        ->and((int) $found->id)->not->toBe((int) $custom->id);
});

it('custom category is only visible to the creating therapist', function (): void {
    $profileA = catTherapist('cat-owner-a@example.com');
    $profileB = catTherapist('cat-owner-b@example.com');
    $service  = app(ITransactionCategoryService::class);

    $service->createCustomCategory('My Private Income', TransactionType::Income, $profileA->user_id);

    $categoriesA = $service->listForTherapist($profileA->user_id, TransactionType::Income)->pluck('name');
    $categoriesB = $service->listForTherapist($profileB->user_id, TransactionType::Income)->pluck('name');

    expect($categoriesA->contains('My Private Income'))->toBeTrue()
        ->and($categoriesB->contains('My Private Income'))->toBeFalse();
});

it('rejects duplicate custom category name for the same therapist', function (): void {
    $profile = catTherapist('dup-cat@example.com');
    $service = app(ITransactionCategoryService::class);

    $service->createCustomCategory('My Service', TransactionType::Income, $profile->user_id);

    expect(fn () => $service->createCustomCategory('My Service', TransactionType::Income, $profile->user_id))
        ->toThrow(ValidationException::class);
});

it('allows same name in different types for same therapist', function (): void {
    $profile = catTherapist('same-name-diff-type@example.com');
    $service = app(ITransactionCategoryService::class);

    $service->createCustomCategory('Consulting', TransactionType::Income, $profile->user_id);
    // Same name but different type — should NOT throw
    $cat = $service->createCustomCategory('Consulting', TransactionType::Expense, $profile->user_id);

    expect($cat)->toBeInstanceOf(TransactionCategory::class);
});

it('allows same custom category name for two different therapists', function (): void {
    $profileA = catTherapist('shared-name-a@example.com');
    $profileB = catTherapist('shared-name-b@example.com');
    $service  = app(ITransactionCategoryService::class);

    $service->createCustomCategory('Physio Fee', TransactionType::Income, $profileA->user_id);
    $catB = $service->createCustomCategory('Physio Fee', TransactionType::Income, $profileB->user_id);

    expect($catB)->toBeInstanceOf(TransactionCategory::class);
});

it('rejects empty category name', function (): void {
    $profile = catTherapist('empty-name@example.com');
    $service = app(ITransactionCategoryService::class);

    expect(fn () => $service->createCustomCategory('   ', TransactionType::Income, $profile->user_id))
        ->toThrow(ValidationException::class);
});

it('CreateCustomCategoryAction persists the selected type', function (): void {
    $profile = catTherapist('action-type@example.com');
    $action  = app(CreateCustomCategoryAction::class);

    $income = $action->execute('Workshop Revenue', TransactionType::Income, $profile->user_id);
    $expense = $action->execute('Office Supplies', TransactionType::Expense, $profile->user_id);

    expect($income->type)->toBe(TransactionType::Income)
        ->and($expense->type)->toBe(TransactionType::Expense);
});

it('re-running transaction category seeder does not duplicate system rows', function (): void {
    $seeder = new TransactionCategorySeeder();
    $seeder->run();

    $countAfterFirst = TransactionCategory::whereNull('therapist_id')->count();

    $seeder->run();

    expect(TransactionCategory::whereNull('therapist_id')->count())->toBe($countAfterFirst);
});

it('seeder creates the final system category set without retired categories', function (): void {
    (new TransactionCategorySeeder())->run();

    $incomeNames = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('type', TransactionType::Income->value)
        ->orderBy('name')
        ->pluck('name')
        ->all();

    $expenseNames = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('type', TransactionType::Expense->value)
        ->orderBy('name')
        ->pluck('name')
        ->all();

    $allNames = array_merge($incomeNames, $expenseNames);

    expect($incomeNames)->toBe([
        'Consultation',
        'Insurance Reimbursement',
        'Other Income',
        'Session Fees',
    ])
        ->and($expenseNames)->toBe([
            'Equipment',
            'Other Expense',
            'Rent',
            'Salaries',
            'Supplies',
            'Utilities',
        ])
        ->and($allNames)->not->toContain('Package / Bundle Sales')
        ->and($allNames)->not->toContain('Electricity')
        ->and($allNames)->not->toContain('Software & Subscriptions')
        ->and($allNames)->not->toContain('Water')
        ->and($allNames)->not->toContain('Internet & Phone')
        ->and($allNames)->not->toContain('Generator / Fuel');
});
