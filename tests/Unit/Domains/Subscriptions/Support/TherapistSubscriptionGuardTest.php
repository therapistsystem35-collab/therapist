<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

function guardTherapistWithEndsAt(Carbon $endsAt): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $endsAt,
    ]);

    return $user->fresh(['therapistProfile']);
}

it('treats a future subscription_ends_at as active', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = guardTherapistWithEndsAt(now()->addDays(10));

    expect(TherapistSubscriptionGuard::isExpired($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isInGraceWindow($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isLockedOut($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::canUsePanelFeatures($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::hasActiveSubscriptionWindow($user))->toBeTrue();

    Carbon::setTestNow();
});

it('treats a recently past subscription_ends_at as post-expiry grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = guardTherapistWithEndsAt(now()->subDay());

    expect(TherapistSubscriptionGuard::isExpired($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isInGraceWindow($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isLockedOut($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::canUsePanelFeatures($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::postExpiryGraceEndsAt($user)?->toDateTimeString())
        ->toBe(now()->subDay()->addDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->toDateTimeString());

    Carbon::setTestNow();
});

it('treats subscription_ends_at past the grace window as locked out', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = guardTherapistWithEndsAt(
        now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->subSecond(),
    );

    expect(TherapistSubscriptionGuard::isExpired($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isInGraceWindow($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isLockedOut($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::canUsePanelFeatures($user))->toBeFalse();

    Carbon::setTestNow();
});

it('keeps grace and locked mutually exclusive once expired', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $graceUser = guardTherapistWithEndsAt(now()->subHours(6));
    $lockedUser = guardTherapistWithEndsAt(now()->subDays(5));

    expect(TherapistSubscriptionGuard::isInGraceWindow($graceUser))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isLockedOut($graceUser))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isInGraceWindow($lockedUser))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isLockedOut($lockedUser))->toBeTrue();

    Carbon::setTestNow();
});

it('treats null subscription_ends_at as neither expired nor locked', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => null,
    ]);
    $user = $user->fresh(['therapistProfile']);

    expect(TherapistSubscriptionGuard::isExpired($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isInGraceWindow($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isLockedOut($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::canUsePanelFeatures($user))->toBeTrue();
});

it('allows reads and only the renew, password, logout and download writes when read only', function (string $method, string $path, bool $allowed): void {
    expect(TherapistSubscriptionGuard::allowsWhileReadOnly(Request::create($path, $method)))->toBe($allowed);
})->with([
    ['GET', '/physio-dashboard', true],
    ['GET', '/api/physio/patients', true],
    ['POST', '/api/physio/subscription', true],
    ['PUT', '/api/physio/settings/password', true],
    ['POST', '/physio-dashboard/logout', true],
    ['POST', '/physio-dashboard/exports/patient-record', true],
    ['POST', '/logout', true],
    ['PUT', '/api/physio/settings/profile', false],
    ['POST', '/api/physio/settings/photo', false],
    ['POST', '/api/physio/daily-briefing', false],
    ['DELETE', '/api/physio/exercises/1', false],
    ['POST', '/api/physio/subscriptionx', false],
]);

it('includes the last instant of the post-expiry grace window before lockout', function (): void {
    Carbon::setTestNow('2026-06-25 10:00:00');

    $endsAt = Carbon::parse('2026-06-22 10:00:00');
    $user = guardTherapistWithEndsAt($endsAt);

    expect(TherapistSubscriptionGuard::isInGraceWindow($user))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isLockedOut($user))->toBeFalse();

    Carbon::setTestNow('2026-06-25 10:00:01');

    $user = $user->fresh(['therapistProfile']);

    expect(TherapistSubscriptionGuard::isInGraceWindow($user))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isLockedOut($user))->toBeTrue();

    Carbon::setTestNow();
});
