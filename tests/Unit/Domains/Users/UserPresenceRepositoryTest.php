<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\Users\Repositories\UserPresenceRepository;
use Illuminate\Support\Carbon;

it('counts distinct users seen since the cutoff by role', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(1)]);
    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(1)]);
    User::factory()->patient()->create(['last_seen_at' => now()->subMinutes(2)]);
    User::factory()->admin()->create(['last_seen_at' => now()->subMinutes(4)]);
    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(10)]);
    User::factory()->patient()->create(['last_seen_at' => null]);

    $counts = app(UserPresenceRepository::class)->countSeenSince(now()->subMinutes(5));

    expect($counts)->toBe([
        'total' => 4,
        'therapists' => 2,
        'patients' => 1,
        'admins' => 1,
    ]);

    Carbon::setTestNow();
});

it('counts a single user once regardless of how recently they were seen in the window', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(3)]);

    $counts = app(UserPresenceRepository::class)->countSeenSince(now()->subMinutes(5));

    expect($counts['total'])->toBe(1)
        ->and($counts['therapists'])->toBe(1);

    Carbon::setTestNow();
});

it('lists therapists seen since the cutoff newest first and excludes other roles', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    $newer = User::factory()->therapist()->create([
        'first_name' => 'Nora',
        'middle_name' => null,
        'last_name' => 'Haddad',
        'last_seen_at' => now()->subMinutes(1),
    ]);
    $older = User::factory()->therapist()->create([
        'first_name' => 'Omar',
        'middle_name' => null,
        'last_name' => 'Khoury',
        'last_seen_at' => now()->subMinutes(4),
    ]);
    User::factory()->patient()->create([
        'first_name' => 'Patient',
        'last_name' => 'Online',
        'last_seen_at' => now()->subMinutes(2),
    ]);
    User::factory()->admin()->create([
        'first_name' => 'Admin',
        'last_name' => 'Online',
        'last_seen_at' => now()->subMinutes(3),
    ]);
    User::factory()->therapist()->create([
        'first_name' => 'Stale',
        'last_name' => 'Therapist',
        'last_seen_at' => now()->subMinutes(10),
    ]);

    $therapists = app(UserPresenceRepository::class)->listTherapistsSeenSince(now()->subMinutes(5));

    expect($therapists->pluck('id')->all())->toBe([(int) $newer->id, (int) $older->id])
        ->and($therapists->map(fn (User $u): string => $u?->fullName() ?? '')->all())->toBe(['Nora Haddad', 'Omar Khoury']);

    Carbon::setTestNow();
});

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

    $names = app(UserPresenceRepository::class)->listTherapistNamesByIds([
        (int) $therapist->id,
        (int) $patient->id,
        0,
        'not-an-id',
    ]);

    expect($names)->toBe(['Lina Nassar']);
});
