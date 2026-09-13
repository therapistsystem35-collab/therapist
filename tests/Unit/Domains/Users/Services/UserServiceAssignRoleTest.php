<?php

declare(strict_types=1);

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;

it('assigns admin role to a user and persists it', function (): void {
    $user = new User([
        'first_name' => 'Alice',
        'last_name' => 'Admin',
        'email' => 'alice@theralink.test',
    ]);
    $user->role = UserRole::Therapist;

    $result = app(UserService::class)->assignRole($user, UserRole::Admin);

    expect($result)->toBe($user)
        ->and($user->role)->toBe(UserRole::Admin)
        ->and($user->isAdmin())->toBeTrue();
});

it('assigns patient role to a user', function (): void {
    $user = new User([
        'first_name' => 'Bob',
        'last_name' => 'Patient',
        'email' => 'bob@theralink.test',
    ]);

    $result = app(UserService::class)->assignRole($user, UserRole::Patient);

    expect($result)->toBe($user)
        ->and($user->role)->toBe(UserRole::Patient)
        ->and($user->isPatient())->toBeTrue();
});

it('assigns therapist role to a user', function (): void {
    $user = new User([
        'first_name' => 'Charlie',
        'last_name' => 'Therapist',
        'email' => 'charlie@theralink.test',
    ]);

    $result = app(UserService::class)->assignRole($user, UserRole::Therapist);

    expect($result)->toBe($user)
        ->and($user->role)->toBe(UserRole::Therapist)
        ->and($user->isTherapist())->toBeTrue();
});
