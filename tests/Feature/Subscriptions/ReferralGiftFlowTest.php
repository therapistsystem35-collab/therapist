<?php

declare(strict_types=1);

use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Support\ReferralGiftSupport;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistSubscriptionTab;
use App\Livewire\PhysioExpiryNoticeModal;
use App\Livewire\PhysioReferralGiftModal;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function referralGiftTherapist(Carbon $subscriptionEndsAt): User
{
    $user = User::factory()->therapist()->create([
        'email' => 'referral-gift.'.uniqid('', true).'@theralink.test',
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $subscriptionEndsAt,
        'referral_gift_granted_at' => null,
        'referral_gift_popup_acknowledged_at' => null,
    ]);

    return $user->fresh(['therapistProfile']);
}

it('grants exactly one month via admin send gift with referral marker', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $giftDays = ReferralGiftSupport::giftDays();
    $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
    $expectedEndsAt = $fromDate->copy()->addDays($giftDays);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistSubscriptionTab::class, ['therapistId' => (int) $profile->id])
        ->call('submitReferralGift', ['notes' => 'Referred friend: Jane Doe'])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed')
        ->assertDispatched('close-referral-gift-modal');

    $profile->refresh();

    $validityDay = AddValidityDay::query()->where('therapist_id', $profile->user_id)->first();
    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();

    expect($giftDays)->toBe(30)
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay->source)->toBe(AddValidityDaySource::ReferralGift)
        ->and($validityDay->days)->toBe(30)
        ->and($validityDay->notes)->toBe('Referral gift: Referred friend: Jane Doe')
        ->and($subscription?->notes)->toBe('Referral gift: Referred friend: Jane Doe')
        ->and($profile->referral_gift_granted_at)->not->toBeNull()
        ->and($profile->referral_gift_popup_acknowledged_at)->toBeNull();
});

it('uses the referral gift prefix when admin notes are empty', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistSubscriptionTab::class, ['therapistId' => (int) $profile->id])
        ->call('submitReferralGift', ['notes' => ''])
        ->assertHasNoErrors();

    $validityDay = AddValidityDay::query()->where('therapist_id', $profile->user_id)->first();

    expect($validityDay?->notes)->toBe(ReferralGiftSupport::NOTES_PREFIX);
});

it('fires referral gift notification immediately on grant', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistSubscriptionTab::class, ['therapistId' => (int) $profile->id])
        ->call('submitReferralGift', ['notes' => 'Referred friend: alex@example.com']);

    $notification = Notification::query()
        ->where('to_user_id', $profile->user_id)
        ->where('type', SystemNotificationType::REFERRAL_GIFT_GRANTED->value)
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->title)->toBe('You got a free month!')
        ->and($notification->message)->toBe('TheraLink gifted you 1 free month because a friend subscribed through you.')
        ->and((int) $notification->from_user_id)->toBe((int) $admin->id);
});

it('shows referral gift popup once on first login after grant', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = referralGiftTherapist(now()->addMonth());
    $user->therapistProfile?->forceFill([
        'referral_gift_granted_at' => now(),
    ])->save();

    $this->actingAs($user);

    Livewire::test(PhysioReferralGiftModal::class)
        ->assertSet('open', true)
        ->assertSee('tm-modal--celebration', false)
        ->assertSee('1 month extended — free, from the TheraLink team!')
        ->call('dismiss')
        ->assertSet('open', false)
        ->assertDispatched('referral-gift-popup-dismissed');

    expect($user->fresh()->therapistProfile?->referral_gift_popup_acknowledged_at)->not->toBeNull();

    Livewire::test(PhysioReferralGiftModal::class)
        ->assertSet('open', false);

    Carbon::setTestNow();
});

it('does not open expiry popup when only referral gift is pending', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = referralGiftTherapist(now()->addMonth());
    $user->therapistProfile?->forceFill([
        'referral_gift_granted_at' => now(),
    ])->save();

    $this->actingAs($user);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('open', false)
        ->assertSet('deferOpen', false);

    Carbon::setTestNow();
});

it('shows referral gift popup before expiry warning on the same login', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = referralGiftTherapist(now()->subDay());
    $user->therapistProfile?->forceFill([
        'referral_gift_granted_at' => now(),
    ])->save();

    $this->actingAs($user);

    Livewire::test(PhysioReferralGiftModal::class)
        ->assertSet('open', true);

    Livewire::test(PhysioExpiryNoticeModal::class)
        ->assertSet('open', false)
        ->assertSet('deferOpen', true)
        ->dispatch('referral-gift-popup-dismissed')
        ->assertSet('open', true)
        ->assertSet('showPlanGrace', true)
        ->assertSet('deferOpen', false)
        ->assertSee('tm-modal--alert', false);

    Carbon::setTestNow();
});

it('validates referral gift notes length', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistSubscriptionTab::class, ['therapistId' => (int) $profile->id])
        ->set('referralGiftData.notes', str_repeat('a', 501))
        ->call('submitReferralGift')
        ->assertDispatched('close-referral-gift-modal');

    expect(AddValidityDay::query()->where('therapist_id', $profile->user_id)->exists())->toBeFalse();
});
