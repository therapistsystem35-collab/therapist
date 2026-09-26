<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService as ExpiryNoticeServiceClass;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Livewire\PhysioExpiryNoticeModal;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function expiryNoticeTherapist(Carbon $subscriptionEndsAt): User
{
    $user = User::factory()->therapist()->create([
        'email' => 'expiry-notice.'.uniqid('', true).'@theralink.test',
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $subscriptionEndsAt,
    ]);

    return $user->fresh(['therapistProfile']);
}

it('shows plan grace popup during post-expiry grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $service = app(ExpiryNoticeServiceClass::class);

    $notice = $service->resolveExpiryNotice($user);

    expect($notice)->not->toBeNull()
        ->and($notice->showPlanGrace)->toBeTrue()
        ->and($notice->planGraceDaysRemaining)->toBeGreaterThan(0);

    Carbon::setTestNow();
});

it('does not show plan grace popup when subscription is active', function (): void {
    $user = expiryNoticeTherapist(now()->addMonth());
    $service = app(ExpiryNoticeServiceClass::class);

    expect($service->resolveExpiryNotice($user))->toBeNull();
});

it('does not show popups when therapist is hard-locked', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(
        now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->subHour(),
    );
    $service = app(ExpiryNoticeServiceClass::class);

    expect($service->resolveExpiryNotice($user))->toBeNull();

    Carbon::setTestNow();
});

it('does not re-show plan grace popup after acknowledgement', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $user->therapistProfile?->forceFill([
        'plan_expiry_popup_acknowledged_at' => now(),
    ])->save();

    $service = app(ExpiryNoticeServiceClass::class);

    expect($service->resolveExpiryNotice($user))->toBeNull();

    Carbon::setTestNow();
});

it('opens livewire modal during plan grace and dismisses with acknowledgement', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('open', true)
        ->assertSet('showPlanGrace', true)
        ->call('dismiss')
        ->assertSet('open', false);

    expect($user->fresh()->therapistProfile?->plan_expiry_popup_acknowledged_at)->not->toBeNull();

    Carbon::setTestNow();
});

it('renders alert styling and unified subscription button for plan grace popup', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('showPlanGrace', true)
        ->assertSee('tm-modal--alert', false)
        ->assertSee('Action required on your account')
        ->assertSee('Go to Subscription')
        ->assertDontSee('View plans')
        ->call('goToSubscription')
        ->assertRedirect('/physio-dashboard/subscription');

    Carbon::setTestNow();
});
