<?php

declare(strict_types=1);

use App\Domains\Finance\Actions\DeleteCustomCategoryAction;
use App\Domains\Finance\Actions\UpdateCustomCategoryAction;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    (new \App\Domains\Finance\Database\Seeders\TransactionCategorySeeder())->run();
});

function customCatTherapist(string $email = 'custom-cat@example.com'): TherapistProfile
{
    $user = User::factory()->therapist()->create(['email' => $email]);

    return TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
}

function customExpenseCategory(int $therapistId, string $name = 'My Expense'): TransactionCategory
{
    return TransactionCategory::create([
        'therapist_id' => $therapistId,
        'type'         => 'expense',
        'name'         => $name,
    ]);
}

// ── UpdateCustomCategoryAction ────────────────────────────────────────────────

it('UpdateCustomCategoryAction rejects renaming a system category', function (): void {
    $profile = customCatTherapist('update-sys@example.com');
    $system  = TransactionCategory::whereNull('therapist_id')->where('name', 'Rent')->firstOrFail();
    $action  = app(UpdateCustomCategoryAction::class);

    expect(fn () => $action->execute($system->id, 'New Rent', $profile->id))
        ->toThrow(AuthorizationException::class);
});

it('UpdateCustomCategoryAction rejects renaming another therapist custom category', function (): void {
    $ownerA  = customCatTherapist('update-owner-a@example.com');
    $ownerB  = customCatTherapist('update-owner-b@example.com');
    $custom  = customExpenseCategory($ownerA->id, 'Private Cat');
    $action  = app(UpdateCustomCategoryAction::class);

    expect(fn () => $action->execute($custom->id, 'Hijacked', $ownerB->id))
        ->toThrow(AuthorizationException::class);
});

it('UpdateCustomCategoryAction succeeds for owner category even with transactions', function (): void {
    $profile = customCatTherapist('update-with-tx@example.com');
    $custom  = customExpenseCategory($profile->id, 'Workshop Costs');
    $action  = app(UpdateCustomCategoryAction::class);

    Transaction::create([
        'therapist_id'            => $profile->id,
        'transaction_category_id' => $custom->id,
        'type'                    => 'expense',
        'amount'                  => '75.00',
        'transaction_date'        => '2026-06-10',
    ]);

    $updated = $action->execute($custom->id, 'Workshop Fees', $profile->id);

    expect($updated->name)->toBe('Workshop Fees')
        ->and(Transaction::where('transaction_category_id', $custom->id)->count())->toBe(1);
});

// ── DeleteCustomCategoryAction ────────────────────────────────────────────────

it('DeleteCustomCategoryAction rejects deleting a system category', function (): void {
    $profile = customCatTherapist('delete-sys@example.com');
    $system  = TransactionCategory::whereNull('therapist_id')->where('name', 'Rent')->firstOrFail();
    $action  = app(DeleteCustomCategoryAction::class);

    expect(fn () => $action->execute($system->id, $profile->id))
        ->toThrow(AuthorizationException::class);
});

it('DeleteCustomCategoryAction rejects deleting another therapist custom category', function (): void {
    $ownerA = customCatTherapist('delete-owner-a@example.com');
    $ownerB = customCatTherapist('delete-owner-b@example.com');
    $custom = customExpenseCategory($ownerA->id, 'Not Yours');
    $action = app(DeleteCustomCategoryAction::class);

    expect(fn () => $action->execute($custom->id, $ownerB->id))
        ->toThrow(AuthorizationException::class);
});

it('DeleteCustomCategoryAction throws CategoryHasTransactionsException when category has transactions', function (): void {
    $profile = customCatTherapist('delete-has-tx@example.com');
    $custom  = customExpenseCategory($profile->id, 'Used Cat');
    $action  = app(DeleteCustomCategoryAction::class);

    Transaction::create([
        'therapist_id'            => $profile->id,
        'transaction_category_id' => $custom->id,
        'type'                    => 'expense',
        'amount'                  => '50.00',
        'transaction_date'        => '2026-06-10',
    ]);

    try {
        $action->execute($custom->id, $profile->id);
        expect(false)->toBeTrue('Expected CategoryHasTransactionsException');
    } catch (CategoryHasTransactionsException $e) {
        expect($e->transactionCount)->toBe(1);
    }
});

it('DeleteCustomCategoryAction succeeds when category has zero transactions', function (): void {
    $profile = customCatTherapist('delete-empty@example.com');
    $custom  = customExpenseCategory($profile->id, 'Empty Cat');
    $action  = app(DeleteCustomCategoryAction::class);

    $action->execute($custom->id, $profile->id);

    expect(TransactionCategory::find($custom->id))->toBeNull();
});

it('getCategoriesForManagement marks system vs custom and includes transaction counts', function (): void {
    $profile = customCatTherapist('manage-list@example.com');
    $custom  = customExpenseCategory($profile->id, 'Counted Cat');
    $service = app(ITransactionCategoryService::class);

    Transaction::create([
        'therapist_id'            => $profile->id,
        'transaction_category_id' => $custom->id,
        'type'                    => 'expense',
        'amount'                  => '25.00',
        'transaction_date'        => '2026-06-10',
    ]);

    $rows = collect($service->getCategoriesForManagement($profile->id, TransactionType::Expense));

    $systemRent = $rows->firstWhere('name', 'Rent');
    $customRow  = $rows->firstWhere('name', 'Counted Cat');

    expect($systemRent['isSystem'])->toBeTrue()
        ->and($systemRent['transactionCount'])->toBe(0)
        ->and($customRow['isSystem'])->toBeFalse()
        ->and($customRow['transactionCount'])->toBe(1);
});

it('updateCustomCategory rejects duplicate name for same therapist', function (): void {
    $profile = customCatTherapist('dup-rename@example.com');
    $service = app(ITransactionCategoryService::class);

    $first  = customExpenseCategory($profile->id, 'Alpha');
    customExpenseCategory($profile->id, 'Beta');

    expect(fn () => $service->updateCustomCategory($first->id, 'Beta', $profile->id))
        ->toThrow(ValidationException::class);
});

it('orphaned internet custom category is absent after cleanup migration', function (): void {
    $profile = customCatTherapist('internet-cleanup@example.com');

    $orphan = TransactionCategory::create([
        'therapist_id' => $profile->id,
        'type'         => 'expense',
        'name'         => 'internet',
    ]);

    expect(TransactionCategory::whereRaw('LOWER(name) = ?', ['internet'])
        ->where('therapist_id', $profile->id)
        ->count())->toBe(1);

    $migration = include database_path('migrations/2026_06_16_000003_cleanup_orphaned_internet_custom_category.php');
    $migration->up();

    expect(TransactionCategory::find($orphan->id))->toBeNull();
});
