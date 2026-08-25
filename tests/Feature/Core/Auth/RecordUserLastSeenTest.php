<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('stamps last_seen_at on authenticated web requests', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    $admin = User::factory()->admin()->create(['last_seen_at' => null]);

    $this->actingAs($admin)->get('/admin-dashboard')->assertOk();

    expect($admin->fresh()->last_seen_at?->equalTo(now()))->toBeTrue();

    Carbon::setTestNow();
});

it('does not stamp last_seen_at for guests', function (): void {
    $this->get('/login')->assertOk();

    expect(User::query()->whereNotNull('last_seen_at')->count())->toBe(0);
});

it('does not rewrite last_seen_at within the two-minute throttle', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    $admin = User::factory()->admin()->create(['last_seen_at' => null]);

    $this->actingAs($admin)->get('/admin-dashboard')->assertOk();
    $firstSeen = $admin->fresh()->last_seen_at;

    Carbon::setTestNow(Carbon::parse('2026-08-25 12:01:00'));
    $this->actingAs($admin)->get('/admin-dashboard')->assertOk();

    expect($admin->fresh()->last_seen_at?->equalTo($firstSeen))->toBeTrue();

    Carbon::setTestNow();
});

it('rewrites last_seen_at after the two-minute throttle', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    $admin = User::factory()->admin()->create(['last_seen_at' => now()]);

    Carbon::setTestNow(Carbon::parse('2026-08-25 12:02:01'));
    $this->actingAs($admin)->get('/admin-dashboard')->assertOk();

    expect($admin->fresh()->last_seen_at?->equalTo(now()))->toBeTrue();

    Carbon::setTestNow();
});
