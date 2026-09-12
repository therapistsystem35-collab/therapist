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
 *   - Request layer  (StorePhysioPatientRules::rules): when called with
 *     $linkingExistingUser = true, Rule::unique('users','email') is dropped
 *     so Laravel does not reject the existing user's own email as a duplicate.
 *     Wire keys are `addForm_*` (Admin / Physio add-patient modals).
 */

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;

it('links an existing user to a different therapist without triggering uniqueness errors', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    $existingUser = User::factory()->patient()->create([
        'email' => 'existing@example.com',
        'phone' => '+96181000001',
    ]);

    Patient::factory()->create([
        'user_id' => $existingUser->id,
        'therapist_id' => $therapistA->user_id,
    ]);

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
        (int) $therapistB->user_id,
        (int) $existingUser->id,
    );

    expect($patient)->toBeInstanceOf(Patient::class)
        ->and((int) $patient->user_id)->toBe((int) $existingUser->id)
        ->and((int) $patient->therapist_id)->toBe((int) $therapistB->user_id);

    expect(User::query()->where('email', 'existing@example.com')->count())->toBe(1);

    expect(Notification::query()
        ->where('to_user_id', $existingUser->id)
        ->where('type', 'therapist_linked')
        ->count())->toBe(1);
});

it('dispatches PatientLinkedToExistingTherapist when linking a multi-therapist patient', function (): void {
    Event::fake([PatientLinkedToExistingTherapist::class]);

    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    $existingUser = User::factory()->patient()->create([
        'email' => 'existing-event@example.com',
        'phone' => '+96181000011',
    ]);

    Patient::factory()->create([
        'user_id' => $existingUser->id,
        'therapist_id' => $therapistA->user_id,
    ]);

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

    app(IPatientService::class)->createForTherapist(
        $data,
        (int) $therapistB->user_id,
        (int) $existingUser->id,
    );

    Event::assertDispatched(PatientLinkedToExistingTherapist::class, function (PatientLinkedToExistingTherapist $event) use ($existingUser, $therapistB): bool {
        return $event->patientUserId === (int) $existingUser->id
            && $event->therapistUserId === (int) $therapistB->user_id;
    });
});

it('returns the existing patient silently when the same user is already linked to the same therapist', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $user = User::factory()->patient()->create([
        'phone' => '+96181000002',
    ]);

    $alreadyLinked = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->user_id,
    ]);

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
        (int) $therapist->user_id,
        (int) $user->id,
    );

    expect($result->id)->toBe($alreadyLinked->id);

    expect(
        Patient::query()
            ->where('user_id', $user->id)
            ->where('therapist_id', $therapist->user_id)
            ->count()
    )->toBe(1);
});

it('drops Rule::unique on email when StorePhysioPatientRules::rules is called for the linking flow', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $form = [
        'addForm_firstName' => 'Linker',
        'addForm_middleName' => null,
        'addForm_lastName' => 'Tester',
        'addForm_dob' => '1990-01-01',
        'addForm_gender' => 'female',
        'addForm_phone' => '+96181000003',
        'addForm_email' => 'taken@example.com',
    ];

    $newUserRules = StorePhysioPatientRules::rules(linkingExistingUser: false);
    $linkUserRules = StorePhysioPatientRules::rules(linkingExistingUser: true);

    $newUserValidator = Validator::make($form, $newUserRules, StorePhysioPatientRules::messages());
    $linkUserValidator = Validator::make($form, $linkUserRules, StorePhysioPatientRules::messages());

    expect($newUserValidator->fails())->toBeTrue()
        ->and($newUserValidator->errors()->has('addForm_email'))->toBeTrue();

    expect($linkUserValidator->fails())->toBeFalse();
});

it('still enforces format and required rules on the linking flow', function (): void {
    $form = [
        'addForm_firstName' => '',
        'addForm_middleName' => null,
        'addForm_lastName' => 'Tester',
        'addForm_dob' => '1990-01-01',
        'addForm_gender' => 'female',
        'addForm_phone' => 'not-a-phone',
        'addForm_email' => null,
    ];

    $validator = Validator::make(
        $form,
        StorePhysioPatientRules::rules(linkingExistingUser: true),
        StorePhysioPatientRules::messages(),
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('addForm_firstName'))->toBeTrue()
        ->and($validator->errors()->has('addForm_phone'))->toBeTrue();
});
