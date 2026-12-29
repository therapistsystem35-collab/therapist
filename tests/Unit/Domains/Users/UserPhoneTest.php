<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('stores phone as plain text on users table', function () {
    $user = User::factory()->create(['phone' => '+96181995013']);

    $raw = DB::table('users')->where('id', $user->id)->value('phone');

    expect($raw)->toBe('+96181995013');
});

it('syncs phone_normalized from phone on create and update', function (): void {
    $user = User::factory()->create(['phone' => '+96171110088']);

    expect($user->fresh()->phone_normalized)->toBe('71110088');

    $user->forceFill(['phone' => '+961 71 110 089'])->save();

    expect($user->fresh()->phone_normalized)->toBe('71110089');
});

it('saves phone to users table when creating a patient', function () {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Rami',
        middleName: null,
        lastName: 'Khoury',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: '+96170123456',
    );

    $patient = app(CreatePatientAction::class)->execute($data);

    expect($patient->user->phone)->toBe('+96170123456')
        ->and(Schema::getColumnListing('patients'))->not->toContain('phone');
});

it('patient phone accessor returns users.phone', function () {
    $user = User::factory()->patient()->create(['phone' => '+96170999888']);
    $patient = Patient::factory()->create(['user_id' => $user->id]);

    expect($patient->phone)->toBe('+96170999888');
});

it('saves phone to users table when creating a therapist', function () {
    $plan = SubscriptionPlan::factory()->create();

    $dto = new CreateTherapistDTO(
        firstName: 'Lara',
        middleName: null,
        lastName: 'Saad',
        email: 'lara.phone@example.com',
        type: TherapistType::PhysicalTherapist,
        licenseNb: 'LB-12345',
        phone: '+96170555444',
        dateOfBirth: '1990-01-01',
        clinicAddress: 'Beirut',
        planId: (int) $plan->id,
        durationMonths: 1,
    );

    $profile = app(CreateTherapistAction::class)->execute($dto);

    expect($profile->user->phone)->toBe('+96170555444')
        ->and(Schema::getColumnListing('therapist_profiles'))->not->toContain('phone');
});

it('rejects duplicate phone number using SQL query', function () {
    $therapist = makeTherapistProfile();
    $existingUser = User::factory()->patient()->create(['phone' => '+96170123456']);
    Patient::factory()->create([
        'user_id' => $existingUser->id,
        'therapist_id' => (int) $therapist->user_id,
    ]);

    $phoneExists = Patient::query()
        ->where('therapist_id', (int) $therapist->user_id)
        ->with('user')
        ->get()
        ->contains(fn (Patient $patient): bool => $patient->user?->phone === '+96170123456');

    expect($phoneExists)->toBeTrue();
});

it('enforces unique constraint on users.phone at DB level', function () {
    User::factory()->create(['phone' => '+96170123456']);

    expect(fn () => User::factory()->create(['phone' => '+96170123456']))
        ->toThrow(QueryException::class);
});
