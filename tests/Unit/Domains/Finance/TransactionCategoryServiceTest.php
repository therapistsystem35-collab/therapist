<?php

declare(strict_types=1);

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

    $incomeCategories = $service->listForTherapist($profile->id, TransactionType::Income);

    expect($incomeCategories)->not->toBeEmpty();
    expect($incomeCategories->pluck('name')->contains('Session Fees'))->toBeTrue();
});

it('custom category is only visible to the creating therapist', function (): void {
    $profileA = catTherapist('cat-owner-a@example.com');
    $profileB = catTherapist('cat-owner-b@example.com');
    $service  = app(ITransactionCategoryService::class);

    $service->createCustomCategory('My Private Income', TransactionType::Income, $profileA->id);

    $categoriesA = $service->listForTherapist($profileA->id, TransactionType::Income)->pluck('name');
    $categoriesB = $service->listForTherapist($profileB->id, TransactionType::Income)->pluck('name');

    expect($categoriesA->contains('My Private Income'))->toBeTrue()
        ->and($categoriesB->contains('My Private Income'))->toBeFalse();
});

it('rejects duplicate custom category name for the same therapist', function (): void {
    $profile = catTherapist('dup-cat@example.com');
    $service = app(ITransactionCategoryService::class);

    $service->createCustomCategory('My Service', TransactionType::Income, $profile->id);

    expect(fn () => $service->createCustomCategory('My Service', TransactionType::Income, $profile->id))
        ->toThrow(ValidationException::class);
});

it('allows same name in different types for same therapist', function (): void {
    $profile = catTherapist('same-name-diff-type@example.com');
    $service = app(ITransactionCategoryService::class);

    $service->createCustomCategory('Consulting', TransactionType::Income, $profile->id);
    // Same name but different type — should NOT throw
    $cat = $service->createCustomCategory('Consulting', TransactionType::Expense, $profile->id);

    expect($cat)->toBeInstanceOf(TransactionCategory::class);
});

it('allows same custom category name for two different therapists', function (): void {
    $profileA = catTherapist('shared-name-a@example.com');
    $profileB = catTherapist('shared-name-b@example.com');
    $service  = app(ITransactionCategoryService::class);

    $service->createCustomCategory('Physio Fee', TransactionType::Income, $profileA->id);
    $catB = $service->createCustomCategory('Physio Fee', TransactionType::Income, $profileB->id);

    expect($catB)->toBeInstanceOf(TransactionCategory::class);
});

it('rejects empty category name', function (): void {
    $profile = catTherapist('empty-name@example.com');
    $service = app(ITransactionCategoryService::class);

    expect(fn () => $service->createCustomCategory('   ', TransactionType::Income, $profile->id))
        ->toThrow(ValidationException::class);
});
