<?php

declare(strict_types=1);

use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Policies\AdminExportRequestPolicy;
use App\Domains\Exports\Policies\PhysioExportRequestPolicy;
use App\Domains\Exports\Policies\TherapistExportRequestPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function exportPhysio(int $id): User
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

it('allows the owning physio to create and download physio exports', function (): void {
    $owner = exportPhysio(10);
    $export = new PhysioExportRequest(['therapist_id' => 10, 'requested_by' => 10]);
    $policy = new PhysioExportRequestPolicy;

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->download($owner, $export))->toBeTrue();
});

it('denies another physio from downloading a physio export', function (): void {
    $intruder = exportPhysio(11);
    $export = new PhysioExportRequest(['therapist_id' => 10, 'requested_by' => 10]);
    $policy = new PhysioExportRequestPolicy;

    expect($policy->download($intruder, $export))->toBeFalse();
});

it('allows only admins to create and download therapist exports', function (): void {
    $admin = new User;
    $admin->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);
    $physio = exportPhysio(10);
    $export = new TherapistExportRequest(['therapist_id' => 10, 'requested_by' => 1]);
    $policy = new TherapistExportRequestPolicy;

    expect($policy->create($admin))->toBeTrue()
        ->and($policy->download($admin, $export))->toBeTrue()
        ->and($policy->create($physio))->toBeFalse()
        ->and($policy->download($physio, $export))->toBeFalse();
});

it('allows the owning admin to create and download admin exports', function (): void {
    $owner = new User;
    $owner->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);
    $intruder = new User;
    $intruder->forceFill([
        'id' => 2,
        'role' => UserRole::Admin,
    ]);
    $export = new AdminExportRequest(['admin_id' => 1, 'requested_by' => 1]);
    $policy = new AdminExportRequestPolicy;

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->download($owner, $export))->toBeTrue()
        ->and($policy->download($intruder, $export))->toBeFalse();
});
