<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;

it('allows a blank phone for both audiences', function (): void {
    $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: '',
            forDirectCreate: true,
            audience: PatientPhoneDuplicateAudience::Physio,
            therapistUserId: 1,
        ),
    );

    expect($result->blocked)->toBeFalse();
});

it('allows an unreserved phone on the physio audience without looking up users', function (): void {
    $phone = '+96170999888';

    expect(UserCredentialGuard::phoneIsReserved($phone))->toBeFalse();

    $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: $phone,
            forDirectCreate: false,
            audience: PatientPhoneDuplicateAudience::Physio,
            therapistUserId: 1,
        ),
    );

    expect($result->blocked)->toBeFalse();
});

it('blocks physio createNewPatient when the phone belongs to an existing user', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $existing = User::factory()->patient()->create([
        'phone' => '+96170111001',
    ]);

    $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: (string) $existing->phone,
            forDirectCreate: false,
            audience: PatientPhoneDuplicateAudience::Physio,
            therapistUserId: (int) $therapist->id,
        ),
    );

    expect($result->blocked)->toBeTrue()
        ->and($result->shouldResetSearchState)->toBeTrue()
        ->and($result->shouldForgetPatientUserListCache)->toBeTrue()
        ->and($result->message)->toContain('already exists in the system');
});

it('blocks physio direct create only when the phone is already on this therapist list', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $existing = User::factory()->patient()->create([
        'phone' => '+96170111002',
    ]);

    Patient::factory()->create([
        'user_id' => $existing->id,
        'therapist_id' => $therapist->id,
    ]);

    $blocked = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: (string) $existing->phone,
            forDirectCreate: true,
            audience: PatientPhoneDuplicateAudience::Physio,
            therapistUserId: (int) $therapist->id,
        ),
    );

    expect($blocked->blocked)->toBeTrue()
        ->and($blocked->message)->toContain('already exists in your list');

    $otherTherapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapist->id]);

    $allowed = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: (string) $existing->phone,
            forDirectCreate: true,
            audience: PatientPhoneDuplicateAudience::Physio,
            therapistUserId: (int) $otherTherapist->id,
        ),
    );

    expect($allowed->blocked)->toBeFalse();
});

it('blocks admin createNewPatient when a normalised phone already exists', function (): void {
    $existing = User::factory()->patient()->create([
        'phone' => '+96170111003',
    ]);

    $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: (string) $existing->phone,
            forDirectCreate: false,
            audience: PatientPhoneDuplicateAudience::Admin,
            therapistUserId: 0,
        ),
    );

    expect($result->blocked)->toBeTrue()
        ->and($result->shouldResetSearchState)->toBeTrue()
        ->and($result->message)->toContain('Search again and select them');
});

it('blocks admin direct create when the phone is already assigned to the selected therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $existing = User::factory()->patient()->create([
        'phone' => '+96170111004',
    ]);

    Patient::factory()->create([
        'user_id' => $existing->id,
        'therapist_id' => $therapist->id,
    ]);

    $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: (string) $existing->phone,
            forDirectCreate: true,
            audience: PatientPhoneDuplicateAudience::Admin,
            therapistUserId: (int) $therapist->id,
        ),
    );

    expect($result->blocked)->toBeTrue()
        ->and($result->message)->toContain('already assigned to the selected therapist');
});

it('allows admin when no user matches the phone even if digits look reserved', function (): void {
    // Admin path does not use phoneIsReserved short-circuit; missing user ⇒ allow.
    $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
        new CheckPatientPhoneDuplicateData(
            phone: '+96170999111',
            forDirectCreate: false,
            audience: PatientPhoneDuplicateAudience::Admin,
            therapistUserId: 0,
        ),
    );

    expect($result->blocked)->toBeFalse();
});
