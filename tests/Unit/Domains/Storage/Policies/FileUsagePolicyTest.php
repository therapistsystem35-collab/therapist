<?php

declare(strict_types=1);

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Policies\FileUsagePolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function storagePhysio(int $id): User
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

it('allows the uploader physio to view and delete file usage', function (): void {
    $owner = storagePhysio(10);
    $usage = new FileUsage(['uploaded_by' => 10]);
    $policy = new FileUsagePolicy;

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->view($owner, $usage))->toBeTrue()
        ->and($policy->delete($owner, $usage))->toBeTrue();
});

it('denies another physio from deleting file usage', function (): void {
    $intruder = storagePhysio(11);
    $usage = new FileUsage(['uploaded_by' => 10]);
    $policy = new FileUsagePolicy;

    expect($policy->delete($intruder, $usage))->toBeFalse();
});

it('allows admins to view and delete any file usage', function (): void {
    $admin = new User;
    $admin->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);
    $usage = new FileUsage(['uploaded_by' => 10]);
    $policy = new FileUsagePolicy;

    expect($policy->view($admin, $usage))->toBeTrue()
        ->and($policy->delete($admin, $usage))->toBeTrue();
});
