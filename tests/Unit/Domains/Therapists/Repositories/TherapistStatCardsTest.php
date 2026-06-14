<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistService;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
});

it('countByStatus returns correct total', function (): void {
    TherapistProfile::factory()->count(3)->create();

    $result = app(ITherapistRepository::class)->countByStatus();

    expect($result['total'])->toBe(3);
});

it('countByStatus returns correct active count', function (): void {
    TherapistProfile::factory()->active()->count(2)->create();
    TherapistProfile::factory()->suspended()->count(1)->create();

    $result = app(ITherapistRepository::class)->countByStatus();

    expect($result['active'])->toBe(2);
});

it('countByStatus returns expiring soon count correctly', function (): void {
    $plan = SubscriptionPlan::factory()->create();

    $therapist1 = TherapistProfile::factory()->active()->create();
    Subscription::factory()->create([
        'therapist_id' => $therapist1->user_id,
        'plan_id' => $plan->id,
        'end_date' => now()->addDays(15),
        'renewal_date' => now()->addDays(15),
    ]);

    $therapist2 = TherapistProfile::factory()->active()->create();
    Subscription::factory()->create([
        'therapist_id' => $therapist2->user_id,
        'plan_id' => $plan->id,
        'end_date' => now()->addDays(60),
        'renewal_date' => now()->addDays(60),
    ]);

    $therapist3 = TherapistProfile::factory()->suspended()->create();
    Subscription::factory()->create([
        'therapist_id' => $therapist3->user_id,
        'plan_id' => $plan->id,
        'end_date' => now()->addDays(10),
        'renewal_date' => now()->addDays(10),
    ]);

    $result = app(ITherapistRepository::class)->countByStatus();

    expect($result['expiring_soon'])->toBe(1);
});

it('stats() result is cached under admin:therapists:stats', function (): void {
    TherapistProfile::factory()->count(2)->create();

    $service = app(ITherapistService::class);
    $service->stats();

    TherapistProfile::factory()->create();

    $cached = $service->stats();

    expect($cached['total'])->toBe(2);
    expect(Cache::has(TherapistService::STATS_CACHE_KEY))->toBeTrue();
});
