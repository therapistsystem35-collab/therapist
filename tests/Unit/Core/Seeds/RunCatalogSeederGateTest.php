<?php

declare(strict_types=1);

use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Gate;

it('allows only admins to run catalog seeders', function (): void {
    $admin = new User;
    $admin->forceFill([
        'id' => 1,
        'role' => UserRole::Admin,
    ]);

    $physio = new User;
    $physio->forceFill([
        'id' => 10,
        'role' => UserRole::Therapist,
    ]);
    $physio->setRelation('therapistProfile', new TherapistProfile([
        'user_id' => 10,
        'type' => TherapistType::PhysicalTherapist,
    ]));

    expect(Gate::forUser($admin)->allows('runCatalogSeeder'))->toBeTrue()
        ->and(Gate::forUser($physio)->denies('runCatalogSeeder'))->toBeTrue();
});
