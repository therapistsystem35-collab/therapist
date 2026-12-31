<?php

declare(strict_types=1);

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\SystemActor;

it('is null when there is no admin', function (): void {
    User::factory()->create(['role' => UserRole::Therapist]);

    expect(SystemActor::userId())->toBeNull();
});

it('is the admin account', function (): void {
    User::factory()->create(['role' => UserRole::Therapist]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    expect(SystemActor::userId())->toBe((int) $admin->id);
});
