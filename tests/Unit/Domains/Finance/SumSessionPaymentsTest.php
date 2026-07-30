<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    (new TransactionCategorySeeder())->run();
});

function sessionPaymentSumTherapist(string $email): User
{
    $user = User::factory()->therapist()->create(['email' => $email]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function recordFee(
    ITransactionService $service,
    User $user,
    int $categoryId,
    string $description,
    float $amount,
    string $date = '2026-07-10',
): void {
    $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $categoryId,
            type: TransactionType::Income,
            description: $description,
            amount: $amount,
            transactionDate: $date,
        ),
        $user->id,
    );
}

it('sums multiple matching Session Fees payments for one session', function (): void {
    $user = sessionPaymentSumTherapist('sum-multi@example.com');
    $service = app(ITransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Ada Lovelace — 2026-07-10', 50.0);
    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Ada Lovelace — 2026-07-10', 60.0);

    $summary = $service->sumSessionPayments($user->id, 'Ada Lovelace', '2026-07-10');

    expect($summary['count'])->toBe(2)
        ->and($summary['total'])->toBe(110.0);
});

it('excludes payments for a different patient or session date', function (): void {
    $user = sessionPaymentSumTherapist('sum-exclude-session@example.com');
    $service = app(ITransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Ada Lovelace — 2026-07-10', 50.0);
    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Ada Lovelace — 2026-07-11', 40.0);
    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Grace Hopper — 2026-07-10', 30.0);

    $summary = $service->sumSessionPayments($user->id, 'Ada Lovelace', '2026-07-10');

    expect($summary['count'])->toBe(1)
        ->and($summary['total'])->toBe(50.0);
});

it('excludes non-Session Fees categories even with matching description', function (): void {
    $user = sessionPaymentSumTherapist('sum-exclude-cat@example.com');
    $service = app(ITransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();
    $other = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Consultation')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Ada Lovelace — 2026-07-10', 50.0);
    recordFee($service, $user, (int) $other->id, 'Session fee — Ada Lovelace — 2026-07-10', 999.0);

    $summary = $service->sumSessionPayments($user->id, 'Ada Lovelace', '2026-07-10');

    expect($summary['count'])->toBe(1)
        ->and($summary['total'])->toBe(50.0);
});

it('escapes % and _ in patient names so they do not act as LIKE wildcards', function (): void {
    $user = sessionPaymentSumTherapist('sum-escape@example.com');
    $service = app(ITransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Ann_Smith — 2026-07-10', 25.0);
    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — AnnXSmith — 2026-07-10', 80.0);
    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — Bob%Lee — 2026-07-10', 15.0);
    recordFee($service, $user, (int) $sessionFees->id, 'Session fee — BobZLee — 2026-07-10', 90.0);

    $underscore = $service->sumSessionPayments($user->id, 'Ann_Smith', '2026-07-10');
    $percent = $service->sumSessionPayments($user->id, 'Bob%Lee', '2026-07-10');

    expect($underscore['count'])->toBe(1)
        ->and($underscore['total'])->toBe(25.0)
        ->and($percent['count'])->toBe(1)
        ->and($percent['total'])->toBe(15.0);
});
