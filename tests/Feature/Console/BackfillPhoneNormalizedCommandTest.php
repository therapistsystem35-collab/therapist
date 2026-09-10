<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('runs backfill in dry-run by default without writing phone_normalized', function (): void {
    $user = User::factory()->create(['phone' => '+96171110055']);
    $user->forceFill(['phone_normalized' => null])->saveQuietly();

    $this->artisan('theralink:backfill-phone-normalized')
        ->assertSuccessful();

    expect($user->fresh()->phone_normalized)->toBeNull();
});

it('writes phone_normalized when --write is passed', function (): void {
    $user = User::factory()->create(['phone' => '+96171110056']);
    $user->forceFill(['phone_normalized' => null])->saveQuietly();

    $this->artisan('theralink:backfill-phone-normalized', ['--write' => true])
        ->assertSuccessful();

    expect($user->fresh()->phone_normalized)->toBe('71110056');
});

it('is idempotent on write', function (): void {
    $user = User::factory()->create(['phone' => '+96171110057']);

    $this->artisan('theralink:backfill-phone-normalized', ['--write' => true])
        ->assertSuccessful();

    $first = $user->fresh()->phone_normalized;

    $this->artisan('theralink:backfill-phone-normalized', ['--write' => true])
        ->assertSuccessful();

    expect($user->fresh()->phone_normalized)->toBe($first);
});

it('logs normalization failures and skips invalid phones', function (): void {
    $user = User::factory()->create(['phone' => 'not-a-phone']);
    $user->forceFill(['phone_normalized' => null])->saveQuietly();

    $this->artisan('theralink:backfill-phone-normalized', ['--write' => true])
        ->expectsOutputToContain('Normalization failures')
        ->assertSuccessful();

    expect($user->fresh()->phone_normalized)->toBeNull();
});

it('reports comparable collision groups without failing the command', function (): void {
    User::withoutEvents(function (): void {
        User::factory()->create([
            'phone' => '+96171110058',
            'phone_normalized' => null,
        ]);
        User::factory()->create([
            'phone' => '71110058',
            'phone_normalized' => null,
        ]);
    });

    $this->artisan('theralink:backfill-phone-normalized')
        ->expectsOutputToContain('Comparable collision groups')
        ->assertSuccessful();
});
