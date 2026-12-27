<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    (new TransactionCategorySeeder)->run();
});

function sessionPaymentSumTherapist(string $email): User
{
    $user = User::factory()->therapist()->create(['email' => $email]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function sessionPaymentSumPatient(User $therapist): Patient
{
    $patientUser = User::factory()->patient()->create();

    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);
}

function recordFee(
    TransactionService $service,
    User $user,
    int $categoryId,
    int $patientId,
    string $sessionDate,
    float $amount,
    string $transactionDate = '2026-07-10',
    ?string $description = null,
): void {
    $service->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: $categoryId,
            type: TransactionType::Income,
            description: $description ?? "Session fee — patient {$patientId} — {$sessionDate}",
            amount: $amount,
            transactionDate: $transactionDate,
            patientId: $patientId,
            sessionDate: $sessionDate,
        ),
        $user->id,
    );
}

it('sums multiple matching Session Fees payments for one patient session day', function (): void {
    $user = sessionPaymentSumTherapist('sum-multi@example.com');
    $patient = sessionPaymentSumPatient($user);
    $service = app(TransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, (int) $patient->id, '2026-07-10', 50.0);
    recordFee($service, $user, (int) $sessionFees->id, (int) $patient->id, '2026-07-10', 60.0);

    $summary = $service->sumSessionPayments($user->id, (int) $patient->id, '2026-07-10');

    expect($summary['count'])->toBe(2)
        ->and($summary['total'])->toBe(110.0);
});

it('excludes payments for a different patient or session date', function (): void {
    $user = sessionPaymentSumTherapist('sum-exclude-session@example.com');
    $ada = sessionPaymentSumPatient($user);
    $grace = sessionPaymentSumPatient($user);
    $service = app(TransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, (int) $ada->id, '2026-07-10', 50.0);
    recordFee($service, $user, (int) $sessionFees->id, (int) $ada->id, '2026-07-11', 40.0);
    recordFee($service, $user, (int) $sessionFees->id, (int) $grace->id, '2026-07-10', 30.0);

    $summary = $service->sumSessionPayments($user->id, (int) $ada->id, '2026-07-10');

    expect($summary['count'])->toBe(1)
        ->and($summary['total'])->toBe(50.0);
});

it('excludes non-Session Fees categories even with matching patient and date', function (): void {
    $user = sessionPaymentSumTherapist('sum-exclude-cat@example.com');
    $patient = sessionPaymentSumPatient($user);
    $service = app(TransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();
    $other = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Consultation')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, (int) $patient->id, '2026-07-10', 50.0);
    recordFee($service, $user, (int) $other->id, (int) $patient->id, '2026-07-10', 999.0);

    $summary = $service->sumSessionPayments($user->id, (int) $patient->id, '2026-07-10');

    expect($summary['count'])->toBe(1)
        ->and($summary['total'])->toBe(50.0);
});

it('returns paid flags by session_date without description LIKE', function (): void {
    $user = sessionPaymentSumTherapist('sum-flags@example.com');
    $patient = sessionPaymentSumPatient($user);
    $service = app(TransactionService::class);
    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    recordFee($service, $user, (int) $sessionFees->id, (int) $patient->id, '2026-07-10', 50.0);
    recordFee($service, $user, (int) $sessionFees->id, (int) $patient->id, '2026-07-12', 40.0);

    $flags = $service->sessionPaymentPaidFlagsByDates(
        $user->id,
        (int) $patient->id,
        ['2026-07-10', '2026-07-11', '2026-07-12'],
    );

    expect($flags)->toBe([
        '2026-07-10' => true,
        '2026-07-11' => false,
        '2026-07-12' => true,
    ]);
});
