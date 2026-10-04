<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Actions\CaptureAdminAnalyticsDailySnapshotAction;
use App\Domains\Analytics\Admin\Models\AdminAnalyticsDailySnapshot;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

it('upserts the same therapist and date idempotently', function (): void {
    $plan = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create(['subscription_ends_at' => now()->addMonth()]);
    Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
    $date = CarbonImmutable::parse('2026-10-02', 'Asia/Beirut');
    $action = app(CaptureAdminAnalyticsDailySnapshotAction::class);

    expect($action->execute($date))->toBe(1)
        ->and($action->execute($date))->toBe(1)
        ->and(AdminAnalyticsDailySnapshot::query()->count())->toBe(1);

    $snapshot = AdminAnalyticsDailySnapshot::query()->firstOrFail();
    expect($snapshot->active)->toBeTrue()
        ->and($snapshot->paying)->toBeTrue()
        ->and($snapshot->snapshot_date->toDateString())->toBe('2026-10-02');
});
