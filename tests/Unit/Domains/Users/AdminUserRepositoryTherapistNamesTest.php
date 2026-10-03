<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\Users\Repositories\AdminUserRepository;

it('lists online admin and therapist accounts by ids and marks the viewer', function (): void {
    $viewer = User::factory()->admin()->create([
        'first_name' => 'Vera',
        'middle_name' => null,
        'last_name' => 'Admin',
    ]);
    $otherAdmin = User::factory()->admin()->create([
        'first_name' => 'Omar',
        'middle_name' => null,
        'last_name' => 'Admin',
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Lina',
        'middle_name' => null,
        'last_name' => 'Nassar',
    ]);
    $patient = User::factory()->patient()->create([
        'first_name' => 'Patient',
        'last_name' => 'Skip',
    ]);

    $rows = app(AdminUserRepository::class)->listOnlineAccountsByIds([
        (int) $therapist->id,
        (int) $otherAdmin->id,
        (int) $viewer->id,
        (int) $patient->id,
        0,
        'not-an-id',
    ], (int) $viewer->id);

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toMatchArray([
            'id' => (int) $viewer->id,
            'name' => 'Vera Admin',
            'role' => 'admin',
            'is_you' => true,
        ])
        ->and($rows[1])->toMatchArray([
            'id' => (int) $otherAdmin->id,
            'name' => 'Omar Admin',
            'role' => 'admin',
            'is_you' => false,
        ])
        ->and($rows[2])->toMatchArray([
            'id' => (int) $therapist->id,
            'name' => 'Lina Nassar',
            'role' => 'therapist',
            'is_you' => false,
        ]);
});
