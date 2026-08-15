<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\Users\Policies\UserPolicy;

it('allows an admin to view and create admin users', function (): void {
    $admin = User::factory()->admin()->create();
    $policy = new UserPolicy;

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue();
});

it('allows an admin to update another admin and themselves', function (): void {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $policy = new UserPolicy;

    expect($policy->update($admin, $admin))->toBeTrue()
        ->and($policy->update($admin, $otherAdmin))->toBeTrue();
});

it('denies updating a therapist through UserPolicy', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    $policy = new UserPolicy;

    expect($policy->update($admin, $therapist))->toBeFalse();
});

it('always denies deleting admin users for now', function (): void {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $policy = new UserPolicy;

    expect($policy->delete($admin, $otherAdmin))->toBeFalse()
        ->and($policy->delete($admin, $admin))->toBeFalse();
});

it('denies therapists from listing or creating admin users', function (): void {
    $therapist = User::factory()->therapist()->create();
    $policy = new UserPolicy;

    expect($policy->viewAny($therapist))->toBeFalse()
        ->and($policy->create($therapist))->toBeFalse()
        ->and($policy->update($therapist, $therapist))->toBeFalse();
});
