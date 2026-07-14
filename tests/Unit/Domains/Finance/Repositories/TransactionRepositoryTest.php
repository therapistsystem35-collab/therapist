<?php

declare(strict_types=1);

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Repositories\ITransactionRepository;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

it('groups transaction series by day bucket using allow-listed expressions', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $incomeCategory = TransactionCategory::firstOrCreate([
        'therapist_id' => null,
        'type' => TransactionType::Income->value,
        'name' => 'Series Income',
    ]);
    $expenseCategory = TransactionCategory::firstOrCreate([
        'therapist_id' => null,
        'type' => TransactionType::Expense->value,
        'name' => 'Series Expense',
    ]);

    Transaction::query()->create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $incomeCategory->id,
        'type' => TransactionType::Income->value,
        'description' => 'Day one income',
        'amount' => 100,
        'transaction_date' => '2026-06-10',
    ]);
    Transaction::query()->create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $expenseCategory->id,
        'type' => TransactionType::Expense->value,
        'description' => 'Day one expense',
        'amount' => 40,
        'transaction_date' => '2026-06-10',
    ]);
    Transaction::query()->create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $incomeCategory->id,
        'type' => TransactionType::Income->value,
        'description' => 'Day two income',
        'amount' => 50,
        'transaction_date' => '2026-06-11',
    ]);

    $series = app(ITransactionRepository::class)->seriesForRange(
        $user->id,
        Carbon::parse('2026-06-10'),
        Carbon::parse('2026-06-11'),
        'day',
    );

    expect($series)->toHaveCount(2)
        ->and($series[0]['income'])->toBe(100.0)
        ->and($series[0]['expense'])->toBe(40.0)
        ->and($series[1]['income'])->toBe(50.0)
        ->and($series[1]['expense'])->toBe(0.0);
});

it('groups transaction series by month bucket using allow-listed expressions', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $incomeCategory = TransactionCategory::firstOrCreate([
        'therapist_id' => null,
        'type' => TransactionType::Income->value,
        'name' => 'Monthly Income',
    ]);

    Transaction::query()->create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $incomeCategory->id,
        'type' => TransactionType::Income->value,
        'description' => 'January income',
        'amount' => 200,
        'transaction_date' => '2026-01-15',
    ]);
    Transaction::query()->create([
        'therapist_id' => $user->id,
        'transaction_category_id' => $incomeCategory->id,
        'type' => TransactionType::Income->value,
        'description' => 'February income',
        'amount' => 300,
        'transaction_date' => '2026-02-10',
    ]);

    $series = app(ITransactionRepository::class)->seriesForRange(
        $user->id,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-02-28'),
        'month',
    );

    expect($series)->toHaveCount(2)
        ->and($series[0]['income'])->toBe(200.0)
        ->and($series[1]['income'])->toBe(300.0);
});
