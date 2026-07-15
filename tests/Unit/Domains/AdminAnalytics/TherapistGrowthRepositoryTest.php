<?php

declare(strict_types=1);

use App\Domains\AdminAnalytics\Interface\Repositories\ITherapistGrowthRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

it('counts new therapists in a date range', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00'));

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'created_at' => now()->subDays(2),
    ]);

    $outsideUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($outsideUser)->create([
        'created_at' => now()->subMonths(2),
    ]);

    $repo = app(ITherapistGrowthRepository::class);
    $count = $repo->countNewInRange(now()->startOfMonth(), now()->endOfMonth());

    expect($count)->toBe(1);

    Carbon::setTestNow();
});

it('returns growth buckets for therapist sign-ups', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-03 12:00:00'));

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'created_at' => Carbon::parse('2026-07-02 10:00:00'),
    ]);

    $repo = app(ITherapistGrowthRepository::class);
    $buckets = $repo->getGrowthBuckets(
        Carbon::parse('2026-07-01')->startOfDay(),
        Carbon::parse('2026-07-03')->endOfDay(),
        true,
    );

    expect(collect($buckets)->firstWhere('bucket_key', '2026-07-02')['count'] ?? 0)->toBe(1);

    Carbon::setTestNow();
});
