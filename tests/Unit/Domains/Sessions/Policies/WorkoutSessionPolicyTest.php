<?php

declare(strict_types=1);

use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Policies\WorkoutSessionPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function sessionPhysioUser(int $id): User
{
    $user = new User;
    $user->forceFill([
        'id' => $id,
        'role' => UserRole::Therapist,
    ]);
    $user->setRelation('therapistProfile', new TherapistProfile([
        'user_id' => $id,
        'type' => TherapistType::PhysicalTherapist,
    ]));

    return $user;
}

it('allows the owning physio to update and delete a session', function (): void {
    $owner = sessionPhysioUser(10);
    $session = new WorkoutSession(['therapist_id' => 10]);
    $policy = new WorkoutSessionPolicy;

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->update($owner, $session))->toBeTrue()
        ->and($policy->delete($owner, $session))->toBeTrue();
});

it('denies another physio from updating a session', function (): void {
    $intruder = sessionPhysioUser(11);
    $session = new WorkoutSession(['therapist_id' => 10]);
    $policy = new WorkoutSessionPolicy;

    expect($policy->update($intruder, $session))->toBeFalse()
        ->and($policy->delete($intruder, $session))->toBeFalse();
});

it('denies patients from creating sessions', function (): void {
    $patient = new User;
    $patient->forceFill([
        'id' => 20,
        'role' => UserRole::Patient,
    ]);
    $policy = new WorkoutSessionPolicy;

    expect($policy->create($patient))->toBeFalse();
});
