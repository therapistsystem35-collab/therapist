<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Policies\InjuryPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function physioUser(int $id): User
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

it('allows the owning physio to view update and delete an injury', function (): void {
    $owner = physioUser(10);
    $injury = new Injury(['therapist_id' => 10]);
    $policy = new InjuryPolicy;

    expect($policy->viewAny($owner))->toBeTrue()
        ->and($policy->create($owner))->toBeTrue()
        ->and($policy->view($owner, $injury))->toBeTrue()
        ->and($policy->update($owner, $injury))->toBeTrue()
        ->and($policy->delete($owner, $injury))->toBeTrue()
        ->and($policy->close($owner, $injury))->toBeTrue()
        ->and($policy->reopen($owner, $injury))->toBeTrue();
});

it('denies another physio from updating an injury', function (): void {
    $intruder = physioUser(11);
    $injury = new Injury(['therapist_id' => 10]);
    $policy = new InjuryPolicy;

    expect($policy->view($intruder, $injury))->toBeFalse()
        ->and($policy->update($intruder, $injury))->toBeFalse()
        ->and($policy->delete($intruder, $injury))->toBeFalse()
        ->and($policy->close($intruder, $injury))->toBeFalse()
        ->and($policy->reopen($intruder, $injury))->toBeFalse();
});

it('denies patients and admins from mutating injuries', function (): void {
    $patient = new User;
    $patient->forceFill([
        'id' => 20,
        'role' => UserRole::Patient,
    ]);
    $admin = new User;
    $admin->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);
    $injury = new Injury(['therapist_id' => 10]);
    $policy = new InjuryPolicy;

    expect($policy->create($patient))->toBeFalse()
        ->and($policy->update($patient, $injury))->toBeFalse()
        ->and($policy->create($admin))->toBeFalse()
        ->and($policy->update($admin, $injury))->toBeFalse();
});
