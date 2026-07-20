<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Actions\CheckTherapistDeletableAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('allows deletion when therapist has no blocking records', function () {
    $profile = TherapistProfile::factory()->create();

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeTrue()
        ->and($result->blockingReasons)->toBe([]);
});

it('blocks deletion when therapist has active patient records', function () {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();

    \App\Domains\Patients\Models\Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $profile->user_id,
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->toContain('This therapist has patient relationship records.');
});

it('blocks deletion when only soft-deleted patient relationships remain', function () {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();

    $patient = \App\Domains\Patients\Models\Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $profile->user_id,
    ]);
    $patient->delete();

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->toContain('This therapist has patient relationship records.');
});

it('blocks deletion when injury records exist with no patient relationships', function () {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();

    Injury::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $profile->user_id,
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->toContain('This therapist has clinical injury records.');
});

it('blocks deletion when appointment records exist with no patients', function () {
    $profile = TherapistProfile::factory()->create();

    AppointmentSchedule::query()->create([
        'therapist_id' => $profile->user_id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00:00',
        'status' => 'scheduled',
        'type' => 'followup',
        'guest_patient_name' => 'Walk-in Guest',
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->toContain('This therapist has appointment records.');
});

it('blocks deletion when transaction records exist with no patients', function () {
    (new TransactionCategorySeeder())->run();

    $profile = TherapistProfile::factory()->create();

    $category = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('type', TransactionType::Income->value)
        ->firstOrFail();

    Transaction::query()->create([
        'therapist_id' => (int) $profile->user_id,
        'transaction_category_id' => $category->id,
        'type' => TransactionType::Income->value,
        'description' => 'Walk-in consultation',
        'amount' => '150.00',
        'transaction_date' => now()->toDateString(),
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->toContain('This therapist has finance transaction records.');
});
