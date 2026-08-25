<?php

declare(strict_types=1);

use App\Domains\AdminAnalytics\Interface\Services\IAdminDashboardService;
use App\Domains\Users\Interface\Repositories\IUserPresenceRepository;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('counts distinct users seen since the cutoff by role', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(1)]);
    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(1)]);
    User::factory()->patient()->create(['last_seen_at' => now()->subMinutes(2)]);
    User::factory()->admin()->create(['last_seen_at' => now()->subMinutes(4)]);
    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(10)]);
    User::factory()->patient()->create(['last_seen_at' => null]);

    $counts = app(IUserPresenceRepository::class)->countSeenSince(now()->subMinutes(5));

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

    $counts = app(IUserPresenceRepository::class)->countSeenSince(now()->subMinutes(5));

    expect($counts['total'])->toBe(1)
        ->and($counts['therapists'])->toBe(1);

    Carbon::setTestNow();
});

it('returns online stats for users seen in the last five minutes', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(1)]);
    User::factory()->patient()->create(['last_seen_at' => now()->subMinutes(4)]);
    User::factory()->therapist()->create(['last_seen_at' => now()->subMinutes(6)]);

    $stats = app(IAdminDashboardService::class)->onlineStats();

    expect($stats)->toBe([
        'total' => 2,
        'therapists' => 1,
        'patients' => 1,
        'admins' => 0,
    ]);

    Carbon::setTestNow();
});
