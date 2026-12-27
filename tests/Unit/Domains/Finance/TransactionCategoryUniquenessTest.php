<?php

declare(strict_types=1);

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Repositories\TransactionCategoryRepository;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function uniquenessTherapistId(): int
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return (int) $user->id;
}

it('refuses a second system category with the same type and name', function (): void {
    $first = app(TransactionCategoryRepository::class)->firstOrCreateSystemCategory('Session Fees', TransactionType::Income);

    expect(fn () => DB::transaction(fn () => TransactionCategory::query()->create([
        'therapist_id' => null,
        'type' => TransactionType::Income->value,
        'name' => 'Session Fees',
    ])))->toThrow(UniqueConstraintViolationException::class);

    expect(app(TransactionCategoryRepository::class)->firstOrCreateSystemCategory('Session Fees', TransactionType::Income)->id)
        ->toBe($first->id)
        ->and(TransactionCategory::query()->whereNull('therapist_id')->where('name', 'Session Fees')->count())->toBe(1);
});

it('answers a 422 when a concurrent request created the same custom name first', function (): void {
    $therapistId = uniquenessTherapistId();
    TransactionCategory::query()->create([
        'therapist_id' => $therapistId,
        'type' => TransactionType::Expense->value,
        'name' => 'Rent',
    ]);

    // The name check ran before the other request's insert committed.
    $repository = new class extends TransactionCategoryRepository
    {
        public function nameExistsForTherapist(int $therapistId, TransactionType $type, string $name): bool
        {
            return false;
        }
    };

    expect(fn () => (new TransactionCategoryService($repository))->createCustomCategory('rent', TransactionType::Expense, $therapistId))
        ->toThrow(ValidationException::class, 'Category already exists.');

    expect(TransactionCategory::query()->where('therapist_id', $therapistId)->count())->toBe(1);
});

it('merges duplicate categories into the oldest before adding the unique indexes', function (): void {
    $therapistId = uniquenessTherapistId();
    $migration = require database_path('migrations/2026_12_27_000001_add_unique_names_to_transaction_categories.php');
    $migration->down();

    $keep = TransactionCategory::query()->create(['therapist_id' => $therapistId, 'type' => 'expense', 'name' => 'Rent']);
    $dupe = TransactionCategory::query()->create(['therapist_id' => $therapistId, 'type' => 'expense', 'name' => 'RENT']);
    $systemKeep = TransactionCategory::query()->create(['therapist_id' => null, 'type' => 'income', 'name' => 'Dup Fees']);
    $systemDupe = TransactionCategory::query()->create(['therapist_id' => null, 'type' => 'income', 'name' => 'Dup Fees']);
    $other = TransactionCategory::query()->create(['therapist_id' => $therapistId, 'type' => 'income', 'name' => 'Rent']);

    $expense = Transaction::query()->create([
        'therapist_id' => $therapistId,
        'transaction_category_id' => $dupe->id,
        'type' => 'expense',
        'description' => 'June rent',
        'amount' => 300,
        'transaction_date' => '2026-06-01',
    ]);
    $income = Transaction::query()->create([
        'therapist_id' => $therapistId,
        'transaction_category_id' => $systemDupe->id,
        'type' => 'income',
        'description' => 'Session',
        'amount' => 40,
        'transaction_date' => '2026-06-02',
    ]);

    $migration->up();

    expect(TransactionCategory::query()->find($dupe->id))->toBeNull()
        ->and(TransactionCategory::query()->find($systemDupe->id))->toBeNull()
        ->and(TransactionCategory::query()->find($keep->id))->not->toBeNull()
        ->and(TransactionCategory::query()->find($other->id))->not->toBeNull()
        ->and((int) $expense->fresh()->transaction_category_id)->toBe((int) $keep->id)
        ->and((int) $income->fresh()->transaction_category_id)->toBe((int) $systemKeep->id);
});
