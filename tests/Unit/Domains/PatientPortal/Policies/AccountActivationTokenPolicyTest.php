<?php

declare(strict_types=1);

use App\Domains\PatientPortal\Policies\AccountActivationTokenPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

it('allows admin and physio to create activation tokens', function (): void {
    $admin = new User(['id' => 1, 'role' => UserRole::Admin]);
    $physio = new User([
        'id' => 10,
        'role' => UserRole::Therapist,
    ]);
    $physio->setRelation('therapistProfile', new TherapistProfile([
        'user_id' => 10,
        'type' => TherapistType::PhysicalTherapist,
    ]));
    $patient = new User(['id' => 20, 'role' => UserRole::Patient]);
    $policy = new AccountActivationTokenPolicy;

    expect($policy->create($admin))->toBeTrue()
        ->and($policy->create($physio))->toBeTrue()
        ->and($policy->create($patient))->toBeFalse();
});
