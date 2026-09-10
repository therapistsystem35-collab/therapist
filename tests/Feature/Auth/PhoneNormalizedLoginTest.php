<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('finds authenticatable user by phone when stored E164 and input uses spaces', function (): void {
    $user = User::factory()->patient()->create([
        'phone' => '+96170333099',
    ]);

    expect(UserCredentialGuard::findAuthenticatableByPhone('961 70 333 099'))->not->toBeNull()
        ->and(UserCredentialGuard::findAuthenticatableByPhone('961 70 333 099')?->id)->toBe($user->id);
});

it('reports phone reserved via phone_normalized for formatted variants', function (): void {
    User::factory()->create(['phone' => '+96170333100']);

    expect(UserCredentialGuard::phoneIsReserved('96170333100'))->toBeTrue();
});

it('falls back to comparable matching for a legacy user awaiting backfill', function (): void {
    $user = User::factory()->patient()->create([
        'phone' => '+961 3 123456',
    ]);
    $user->forceFill(['phone_normalized' => null])->saveQuietly();

    expect(UserCredentialGuard::findAuthenticatableByPhone('03123456')?->id)->toBe($user->id)
        ->and(UserCredentialGuard::phoneIsReserved('03123456'))->toBeTrue();
});
