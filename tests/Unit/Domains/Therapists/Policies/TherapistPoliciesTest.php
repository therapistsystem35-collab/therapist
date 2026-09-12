<?php

declare(strict_types=1);

use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Policies\QuotaLimitPolicy;
use App\Domains\Therapists\Policies\TherapistLocationPolicy;
use App\Domains\Therapists\Policies\TherapistProfilePolicy;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function therapistPolicyPhysio(int $userId, int $profileId): User
{
    $user = new User;
    $user->forceFill([
        'id' => $userId,
        'role' => UserRole::Therapist,
    ]);
    $profile = new TherapistProfile;
    $profile->forceFill([
        'id' => $profileId,
        'user_id' => $userId,
        'type' => TherapistType::PhysicalTherapist,
    ]);
    $user->setRelation('therapistProfile', $profile);

    return $user;
}

function therapistPolicyAdmin(): User
{
    $admin = new User;
    $admin->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);

    return $admin;
}

it('allows admin and owning physio to update a therapist profile', function (): void {
    $admin = therapistPolicyAdmin();
    $owner = therapistPolicyPhysio(10, 100);
    $profile = new TherapistProfile(['id' => 100, 'user_id' => 10]);
    $policy = new TherapistProfilePolicy;

    expect($policy->update($admin, $profile))->toBeTrue()
        ->and($policy->update($owner, $profile))->toBeTrue();
});

it('denies another physio from updating a therapist profile', function (): void {
    $intruder = therapistPolicyPhysio(11, 101);
    $profile = new TherapistProfile(['id' => 100, 'user_id' => 10]);
    $policy = new TherapistProfilePolicy;

    expect($policy->update($intruder, $profile))->toBeFalse();
});

it('allows only admins to assign plans', function (): void {
    $admin = therapistPolicyAdmin();
    $owner = therapistPolicyPhysio(10, 100);
    $profile = new TherapistProfile(['id' => 100, 'user_id' => 10]);
    $policy = new TherapistProfilePolicy;

    expect($policy->assignPlan($admin, $profile))->toBeTrue()
        ->and($policy->assignPlan($owner, $profile))->toBeFalse();
});

it('allows only admins to manage quota limits', function (): void {
    $admin = therapistPolicyAdmin();
    $physio = therapistPolicyPhysio(10, 100);
    $quota = new QuotaLimit(['therapist_id' => 10]);
    $policy = new QuotaLimitPolicy;

    expect($policy->create($admin))->toBeTrue()
        ->and($policy->delete($admin, $quota))->toBeTrue()
        ->and($policy->create($physio))->toBeFalse()
        ->and($policy->delete($physio, $quota))->toBeFalse();
});

it('allows owning physio to update their locations and denies others', function (): void {
    $owner = therapistPolicyPhysio(10, 100);
    $intruder = therapistPolicyPhysio(11, 101);
    $location = new TherapistLocation(['therapist_profile_id' => 100]);
    $policy = new TherapistLocationPolicy;

    expect($policy->update($owner, $location))->toBeTrue()
        ->and($policy->delete($owner, $location))->toBeTrue()
        ->and($policy->update($intruder, $location))->toBeFalse();
});
