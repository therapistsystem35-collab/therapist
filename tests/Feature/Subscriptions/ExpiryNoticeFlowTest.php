<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Services\ExpiryNoticeService as ExpiryNoticeServiceClass;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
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

function seedAiCatalog(): AddonCatalog
{
    return AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );
}

function expiredAiAddonFor(User $user, Carbon $periodEndsAt): TherapistAddon
{
    $catalog = seedAiCatalog();

    $addon = TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Expired,
        'auto_renew' => true,
        'started_at' => $periodEndsAt->copy()->subMonth(),
        'current_period_ends_at' => $periodEndsAt,
        'cancelled_at' => null,
        'activated_by' => $user->id,
        'expiry_popup_acknowledged_at' => null,
    ]);

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => $periodEndsAt->copy()->subMonth(),
    ]);

    return $addon;
}

it('shows plan grace popup during post-expiry grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $service = app(ExpiryNoticeServiceClass::class);

    $notice = $service->resolveForUser($user);

    expect($notice)->not->toBeNull()
        ->and($notice->showPlanGrace)->toBeTrue()
        ->and($notice->showAiExpiry)->toBeFalse()
        ->and($notice->planGraceDaysRemaining)->toBeGreaterThan(0);

    Carbon::setTestNow();
});

it('does not show plan grace popup when subscription is active', function (): void {
    $user = expiryNoticeTherapist(now()->addMonth());
    $service = app(ExpiryNoticeServiceClass::class);

    expect($service->resolveForUser($user))->toBeNull();
});

it('does not show popups when therapist is hard-locked', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(
        now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->subHour(),
    );
    $service = app(ExpiryNoticeServiceClass::class);

    expect($service->resolveForUser($user))->toBeNull();

    Carbon::setTestNow();
});

it('does not re-show plan grace popup after acknowledgement', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $user->therapistProfile?->forceFill([
        'plan_expiry_popup_acknowledged_at' => now(),
    ])->save();

    $service = app(ExpiryNoticeServiceClass::class);

    expect($service->resolveForUser($user))->toBeNull();

    Carbon::setTestNow();
});

it('shows ai expiry popup when ai addon period has ended', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->addMonth());
    expiredAiAddonFor($user, now()->subDay());

    $service = app(ExpiryNoticeServiceClass::class);
    $notice = $service->resolveForUser($user);

    expect($notice)->not->toBeNull()
        ->and($notice->showPlanGrace)->toBeFalse()
        ->and($notice->showAiExpiry)->toBeTrue();

    Carbon::setTestNow();
});

it('shows combined popup when plan grace and ai expiry both apply', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    expiredAiAddonFor($user, now()->subDay());

    $notice = app(ExpiryNoticeServiceClass::class)->resolveForUser($user);

    expect($notice)->not->toBeNull()
        ->and($notice->showPlanGrace)->toBeTrue()
        ->and($notice->showAiExpiry)->toBeTrue();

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

it('acknowledges ai expiry independently from plan grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->addMonth());
    $addon = expiredAiAddonFor($user, now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('showAiExpiry', true)
        ->call('dismiss');

    expect($addon->fresh()->expiry_popup_acknowledged_at)->not->toBeNull();

    Carbon::setTestNow();
});

it('renders alert styling and unified subscription button for plan grace popup', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('showPlanGrace', true)
        ->assertSet('showAiExpiry', false)
        ->assertSee('tm-modal--alert', false)
        ->assertSee('Action required on your account')
        ->assertSee('Go to Subscription')
        ->assertDontSee('View plans')
        ->assertDontSee('Renew AI Assistant')
        ->call('goToSubscription')
        ->assertRedirect('/physio-dashboard/subscription');

    Carbon::setTestNow();
});

it('renders alert styling and unified subscription button for ai expiry popup', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->addMonth());
    expiredAiAddonFor($user, now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('showPlanGrace', false)
        ->assertSet('showAiExpiry', true)
        ->assertSee('tm-modal--alert', false)
        ->assertSee('Go to Subscription')
        ->assertDontSee('View plans')
        ->assertDontSee('Renew AI Assistant')
        ->call('goToSubscription')
        ->assertRedirect('/physio-dashboard/subscription');

    Carbon::setTestNow();
});

it('renders one unified subscription button for combined expiry popup', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = expiryNoticeTherapist(now()->subDay());
    expiredAiAddonFor($user, now()->subDay());
    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('showPlanGrace', true)
        ->assertSet('showAiExpiry', true)
        ->assertSee('Subscription & add-on notice')
        ->assertSee('tm-modal--alert', false)
        ->assertSee('Go to Subscription')
        ->assertDontSee('View plans')
        ->assertDontSee('Renew AI Assistant')
        ->call('goToSubscription')
        ->assertRedirect('/physio-dashboard/subscription');

    Carbon::setTestNow();
});
