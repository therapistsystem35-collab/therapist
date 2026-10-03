<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\Users\Repositories\AdminUserRepository;

it('lists therapist names by ids and ignores non-therapist ids', function (): void {
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Lina',
        'middle_name' => null,
        'last_name' => 'Nassar',
    ]);
    $patient = User::factory()->patient()->create([
        'first_name' => 'Patient',
        'last_name' => 'Skip',
    ]);
    User::factory()->therapist()->create([
        'first_name' => 'Other',
        'last_name' => 'Therapist',
    ]);

    $names = app(AdminUserRepository::class)->listTherapistNamesByIds([
        (int) $therapist->id,
        (int) $patient->id,
        0,
        'not-an-id',
    ]);

    expect($names)->toBe(['Lina Nassar']);
});
