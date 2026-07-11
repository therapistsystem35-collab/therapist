<?php

declare(strict_types=1);

use App\Console\Commands\GrantSubscriptionExpiryGraceCommand;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Services\SubscriptionExpiryGraceService;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('grants 3 grace days and sends renewal notification when subscription expires tomorrow', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDay(),
    ]);

    $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
    $expectedEndsAt = $fromDate->copy()->addDays(SubscriptionExpiryGraceService::GRACE_DAYS);

    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    $profile->refresh();

    $validityDay = AddValidityDay::query()->where('therapist_id', $user->id)->first();
    $notification = Notification::query()
        ->where('to_user_id', $user->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->first();
    $adminNotification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->first();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay->days)->toBe(SubscriptionExpiryGraceService::GRACE_DAYS)
        ->and($validityDay->notes)->toBe(SubscriptionExpiryGraceService::GRACE_NOTES)
        ->and($notification)->not->toBeNull()
        ->and((int) $notification->from_user_id)->toBe((int) $admin->id)
        ->and($notification->title)->toBe('Subscription Expiring Tomorrow')
        ->and($adminNotification)->not->toBeNull()
        ->and($adminNotification->title)->toBe('Therapist Should Renew Plan')
        ->and($adminNotification->message)->toContain('should renew their subscription plan');

    Carbon::setTestNow();
});

it('grants 3 grace days and sends renewal notification when subscription expires today', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now(),
    ]);

    $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
    $expectedEndsAt = $fromDate->copy()->addDays(SubscriptionExpiryGraceService::GRACE_DAYS);

    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    $profile->refresh();

    $notification = Notification::query()
        ->where('to_user_id', $user->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->first();
    $adminNotification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->first();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(1)
        ->and($notification)->not->toBeNull()
        ->and($notification->title)->toBe('Subscription Expiring Today')
        ->and($adminNotification)->not->toBeNull()
        ->and($adminNotification->title)->toBe('Therapist Should Renew Plan');

    Carbon::setTestNow();
});

it('skips therapists whose subscription is not expiring today or tomorrow', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    expect(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and(Notification::query()->where('to_user_id', $user->id)->count())->toBe(0);

    Carbon::setTestNow();
});

it('does not grant grace twice when the command runs again the same day', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDay(),
    ]);

    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();
    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    expect(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(1)
        ->and(Notification::query()
            ->where('to_user_id', $user->id)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->count())->toBe(1);

    Carbon::setTestNow();
});
