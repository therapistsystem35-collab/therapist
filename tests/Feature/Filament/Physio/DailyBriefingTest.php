<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;
use App\Livewire\PhysioDailyBriefing;
use App\Livewire\PhysioExpiryNoticeModal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

function dailyBriefingTherapist(?Carbon $subscriptionEndsAt = null): User
{
    $user = User::factory()->therapist()->create([
        'last_name' => 'Khoury',
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $subscriptionEndsAt ?? now()->addMonth(),
        'currency' => 'USD',
        'lbp_rate' => 90000,
    ]);

    return $user->fresh(['therapistProfile']);
}

beforeEach(function (): void {
    Cache::store('array')->flush();
    $this->app->instance(DailyBriefingSeenStore::class, new DailyBriefingSeenStore('array'));
});

it('sets pendingAutoOpen without prefetching when unseen and no higher-priority popup', function (): void {
    Carbon::setTestNow('2026-09-12 10:00:00');

    $user = dailyBriefingTherapist();
    $this->actingAs($user);

    Livewire::test(PhysioDailyBriefing::class)
        ->assertSet('pendingAutoOpen', true)
        ->assertSet('deferOpen', false)
        ->assertSet('loaded', false)
        ->call('loadForOpen')
        ->assertSet('loaded', true)
        ->assertSet('pendingAutoOpen', false)
        ->assertSee('Daily briefing')
        ->assertSee('Welcome back, Dr. Khoury.');

    expect(app(DailyBriefingSeenStore::class)->hasSeenToday((int) $user->id))->toBeTrue();

    Carbon::setTestNow();
});

it('does not auto-open again after seen today', function (): void {
    Carbon::setTestNow('2026-09-12 10:00:00');

    $user = dailyBriefingTherapist();
    $this->actingAs($user);

    app(DailyBriefingSeenStore::class)->markSeenToday((int) $user->id);

    Livewire::test(PhysioDailyBriefing::class)
        ->assertSet('pendingAutoOpen', false)
        ->assertSet('loaded', false);

    Carbon::setTestNow();
});

it('signals client open from header even after already seen', function (): void {
    Carbon::setTestNow('2026-09-12 10:00:00');

    $user = dailyBriefingTherapist();
    $this->actingAs($user);

    app(DailyBriefingSeenStore::class)->markSeenToday((int) $user->id);

    Livewire::test(PhysioDailyBriefing::class)
        ->assertSet('pendingAutoOpen', false)
        ->dispatch('open-daily-briefing')
        ->assertSet('signalClientOpen', true)
        ->call('loadForOpen')
        ->assertSet('loaded', true)
        ->assertSet('signalClientOpen', false)
        ->assertSee('Got it');

    Carbon::setTestNow();
});

it('defers auto-open while referral gift popup is pending', function (): void {
    Carbon::setTestNow('2026-09-12 10:00:00');

    $user = dailyBriefingTherapist();
    $user->therapistProfile?->forceFill([
        'referral_gift_granted_at' => now(),
        'referral_gift_popup_acknowledged_at' => null,
    ])->save();
    $this->actingAs($user->fresh(['therapistProfile']));

    Livewire::test(PhysioDailyBriefing::class)
        ->assertSet('deferOpen', true)
        ->assertSet('pendingAutoOpen', false)
        ->assertSet('loaded', false);

    Carbon::setTestNow();
});

it('arms pendingAutoOpen after higher-priority popups dismiss', function (): void {
    Carbon::setTestNow('2026-09-12 10:00:00');

    $user = dailyBriefingTherapist();
    $user->therapistProfile?->forceFill([
        'referral_gift_granted_at' => now(),
        'referral_gift_popup_acknowledged_at' => null,
    ])->save();
    $this->actingAs($user->fresh(['therapistProfile']));

    $component = Livewire::test(PhysioDailyBriefing::class)
        ->assertSet('deferOpen', true)
        ->assertSet('loaded', false);

    app(TherapistSubscriptionPopupService::class)
        ->acknowledgeReferralGift($user->fresh(['therapistProfile']));
    $this->actingAs($user->fresh(['therapistProfile']));

    $component
        ->dispatch('referral-gift-popup-dismissed')
        ->assertSet('deferOpen', false)
        ->assertSet('pendingAutoOpen', true)
        ->assertSet('loaded', false);

    Carbon::setTestNow();
});

it('dispatches expiry-notice-popup-dismissed when expiry modal is dismissed', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = dailyBriefingTherapist(now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('open', true)
        ->call('dismiss')
        ->assertSet('open', false)
        ->assertDispatched('expiry-notice-popup-dismissed');

    Carbon::setTestNow();
});
