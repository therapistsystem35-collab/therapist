<?php

declare(strict_types=1);

/**
 * Gate deny coverage for Wave C Policies (no Livewire / no DB rows required).
 */

use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Gate;

function waveCPhysio(int $id): User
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

it('denies Gate download delete for cross-tenant storage and export actors', function (): void {
    $owner = waveCPhysio(10);
    $intruder = waveCPhysio(11);
    $admin = new User;
    $admin->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);

    $usage = new FileUsage(['uploaded_by' => 10]);
    $physioExport = new PhysioExportRequest(['therapist_id' => 10, 'requested_by' => 10]);
    $therapistExport = new TherapistExportRequest(['therapist_id' => 10, 'requested_by' => 1]);

    expect(Gate::forUser($owner)->allows('delete', $usage))->toBeTrue()
        ->and(Gate::forUser($intruder)->denies('delete', $usage))->toBeTrue()
        ->and(Gate::forUser($intruder)->denies('download', $physioExport))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('download', $physioExport))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('download', $therapistExport))->toBeTrue()
        ->and(Gate::forUser($owner)->denies('download', $therapistExport))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', TherapistExportRequest::class))->toBeTrue();
});
