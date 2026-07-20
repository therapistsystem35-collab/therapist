<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

it('treats past subscription_ends_at as expired for therapists', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->subMinute(),
    ]);

    expect(TherapistSubscriptionGuard::isExpired($user->fresh()))->toBeTrue()
        ->and(TherapistSubscriptionGuard::canUsePanelFeatures($user->fresh()))->toBeFalse()
        ->and(TherapistSubscriptionGuard::hasActiveSubscriptionWindow($user->fresh()))->toBeFalse();

    Carbon::setTestNow();
});

it('allowlists subscription and logout paths when expired', function (): void {
    $subscription = Request::create('/physio-dashboard/subscription', 'GET');
    $logout = Request::create('/physio-dashboard/logout', 'POST');
    $dashboard = Request::create('/physio-dashboard', 'GET');
    $livewire = Request::create('/livewire/update', 'POST', [], [], [], [
        'HTTP_REFERER' => 'http://localhost/physio-dashboard/subscription',
    ]);

    expect(TherapistSubscriptionGuard::isAllowlistedWhenExpired($subscription))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isAllowlistedWhenExpired($logout))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isAllowlistedWhenExpired($dashboard))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isAllowlistedWhenExpired($livewire))->toBeTrue();
});
