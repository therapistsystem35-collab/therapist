<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Repositories\TherapistLimitsRepository;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

/**
 * Therapist with a 100 MB quota, $usedMb of stored files, and a subscription
 * ending at $endsAt.
 */
function therapistLimitsFixture(int $usedMb, ?Carbon $endsAt): TherapistProfile
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_storage' => 100,
        'subscription_ends_at' => $endsAt,
    ]);

    if ($usedMb > 0) {
        FileUsage::factory()->create([
            'user_id' => $user->id,
            'uploaded_by' => $user->id,
            'file_size' => $usedMb * 1024 * 1024,
        ]);
    }

    return $profile;
}

function therapistLimitsRowFor(TherapistProfile $profile): ?object
{
    return collect(app(TherapistLimitsRepository::class)->listNearLimits(50))
        ->first(static fn (object $row): bool => $row->profileId === (int) $profile->id);
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('does not label a subscription ending in 11 months as expiring', function (): void {
    $profile = therapistLimitsFixture(90, now()->addMonths(11));

    $row = therapistLimitsRowFor($profile);

    expect($row)->not->toBeNull()
        ->and($row->limitType)->toBe('storage')
        ->and($row->limitTypeLabel)->toBe('Storage near limit');
});

it('labels storage and subscription when both are within limits windows', function (): void {
    $profile = therapistLimitsFixture(90, now()->addDays(10));

    expect(therapistLimitsRowFor($profile)?->limitType)->toBe('storage_and_subscription');
});

it('labels a subscription ending within 30 days with normal storage as expiring', function (): void {
    $profile = therapistLimitsFixture(10, now()->addDays(10));

    $row = therapistLimitsRowFor($profile);

    expect($row?->limitType)->toBe('subscription')
        ->and($row?->limitTypeLabel)->toBe('Subscription expiring');
});

it('excludes therapists with normal storage and a distant subscription end', function (): void {
    $profile = therapistLimitsFixture(10, now()->addMonths(11));

    expect(therapistLimitsRowFor($profile))->toBeNull();
});
