<?php

declare(strict_types=1);

/*
 * Regression coverage for the "skip uniqueness when linking existing user" fix.
 *
 * The bug being prevented:
 *   When a therapist picked an existing user from the system search dropdown,
 *   the Add Patient flow ran phone + email uniqueness checks anyway. Of course
 *   they failed — the user's phone and email are by definition already in the
 *   system; that's why they are "existing". The submit was blocked with
 *   "This email address is already registered."
 *
 * Two layers of defense are exercised here:
 *   - Service layer  (PatientService::createForTherapist): no uniqueness checks
 *     in the existingUserId branch; the (user_id, therapist_id) unique
 *     constraint is handled by the duplicate-link guard returning silently.
 *   - Request layer  (StorePhysioPatientRequest::rules): when called with
 *     $linkingExistingUser = true, Rule::unique('users','email') is dropped
 *     so Laravel does not reject the existing user's own email as a duplicate.
 */

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StorePhysioPatientRequest;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Validator;

it('links an existing user to a different therapist without triggering uniqueness errors', function (): void {
    // Two independent therapists. Therapist A already has the user as a
    // patient; therapist B will try to link the same user from the
    // system dropdown. The current shared user therefore has a phone
    // AND an email already in the system — the exact preconditions
    // that triggered the bug.
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    $existingUser = User::factory()->patient()->create([
        'email' => 'existing@example.com',
        'phone' => '+96181000001',
    ]);

    Patient::factory()->create([
        'user_id' => $existingUser->id,
        'therapist_id' => $therapistA->id,
    ]);

    // The DTO's identity fields are ignored on the linking path; the
    // service reuses the existing users row untouched. They are filled
    // with placeholders here purely to satisfy the DTO's non-null types.
    $data = new CreatePatientData(
        therapistUserId: (int) $therapistB->user_id,
        firstName: 'Ignored',
        middleName: null,
        lastName: 'Ignored',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: $existingUser->phone,
        email: $existingUser->email,
    );

    $patient = app(IPatientService::class)->createForTherapist(
        $data,
        (int) $therapistB->id,
        (int) $existingUser->id,
    );

    expect($patient)->toBeInstanceOf(Patient::class)
        ->and((int) $patient->user_id)->toBe((int) $existingUser->id)
        ->and((int) $patient->therapist_id)->toBe((int) $therapistB->id);

    // No new users row was created — the existing user was reused.
    expect(User::query()->where('email', 'existing@example.com')->count())->toBe(1);
});

it('returns the existing patient silently when the same user is already linked to the same therapist', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $user = User::factory()->patient()->create([
        'phone' => '+96181000002',
    ]);

    $alreadyLinked = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->id,
    ]);

    // Identity fields again are unused on the linking path.
    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Whatever',
        middleName: null,
        lastName: 'Whatever',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: $user->phone,
        email: null,
    );

    $result = app(IPatientService::class)->createForTherapist(
        $data,
        (int) $therapist->id,
        (int) $user->id,
    );

    expect($result->id)->toBe($alreadyLinked->id);

    expect(
        Patient::query()
            ->where('user_id', $user->id)
            ->where('therapist_id', $therapist->id)
            ->count()
    )->toBe(1);
});

it('drops Rule::unique on email when StorePhysioPatientRequest::rules is called for the linking flow', function (): void {
    // An email that genuinely exists in the users table. With the
    // unique rule active this MUST fail validation; with the unique
    // rule dropped (linking flow) it MUST pass.
    User::factory()->create(['email' => 'taken@example.com']);

    $form = [
        'createForm' => [
            'first_name' => 'Linker',
            'middle_name' => null,
            'last_name' => 'Tester',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => '+96181000003',
            'email' => 'taken@example.com',
        ],
    ];

    $newUserRules = StorePhysioPatientRequest::rules(false);
    $linkUserRules = StorePhysioPatientRequest::rules(true);

    $newUserValidator = Validator::make($form, $newUserRules, StorePhysioPatientRequest::messages());
    $linkUserValidator = Validator::make($form, $linkUserRules, StorePhysioPatientRequest::messages());

    expect($newUserValidator->fails())->toBeTrue()
        ->and($newUserValidator->errors()->has('createForm.email'))->toBeTrue();

    expect($linkUserValidator->fails())->toBeFalse();
});

it('still enforces format and required rules on the linking flow', function (): void {
    // Skipping uniqueness must NOT also disable shape validation. A
    // missing first_name and a malformed phone must still error even
    // when linking an existing user.
    $form = [
        'createForm' => [
            'first_name' => '',
            'middle_name' => null,
            'last_name' => 'Tester',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => 'not-a-phone',
            'email' => null,
        ],
    ];

    $validator = Validator::make(
        $form,
        StorePhysioPatientRequest::rules(true),
        StorePhysioPatientRequest::messages(),
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('createForm.first_name'))->toBeTrue()
        ->and($validator->errors()->has('createForm.phone'))->toBeTrue();
});
