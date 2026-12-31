<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Actions\NotifyAccountLockoutAction;
use App\Core\Auth\Jobs\DispatchAccountLockoutNotificationJob;
use App\Core\Auth\Services\LoginAttemptService;
use App\Domains\Notifications\Models\Notification as InAppNotification;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\AccountLockedNotification;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    RateLimiter::clear('login-ip:127.0.0.1');
    Cache::store('database')->flush();
});

function postFailedLoginForLockout(string $email, string $password = 'wrong-password'): TestResponse
{
    return test()->post(route('login.store'), withTurnstile([
        'email' => $email,
        'password' => $password,
    ]));
}

it('notifies the account owner when the first lock stage is reached', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    for ($i = 1; $i <= LoginAttemptService::MAX_ATTEMPTS_STAGE1; $i++) {
        postFailedLoginForLockout($user->email, 'wrong-'.$i)
            ->assertSessionHasErrors('email');
    }

    Notification::assertSentTo($user, AccountLockedNotification::class);
    Notification::assertSentTimes(AccountLockedNotification::class, 1);

    expect(InAppNotification::query()
        ->where('to_user_id', $admin->id)
        ->where('title', 'Account Temporarily Locked')
        ->count())->toBe(1);

    expect(AuditLog::query()
        ->where('action', 'user.account_lockout_notified')
        ->where('entity_id', $user->id)
        ->count())->toBe(1);
});

it('does not send additional lockout notifications while the account remains locked', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE1,
        'locked_until' => now()->addMinutes(LoginAttemptService::LOCKOUT_STAGE1_MINUTES),
        'blocked_at' => null,
    ]);

    $response = postFailedLoginForLockout($user->email, 'wrong-while-locked');

    $response->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->get('email'))
        ->toBe([LoginAttemptService::temporaryLockMessage($user->locked_until)]);

    Notification::assertNothingSent();

    $user->refresh();
    expect($user->login_attempts)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE1);
});

it('notifies the account owner when the second lock stage is reached', function (): void {
    Notification::fake();

    User::factory()->admin()->create();
    $user = User::factory()->create([
        'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE2 - 1,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    postFailedLoginForLockout($user->email, 'wrong-stage2')
        ->assertSessionHasErrors('email');

    Notification::assertSentTo($user, AccountLockedNotification::class);
    Notification::assertSentTimes(AccountLockedNotification::class, 1);

    expect(InAppNotification::query()
        ->where('title', 'Account locked after repeated attempts')
        ->count())->toBe(1);
});

it('uses email when the account has an email on file', function (): void {
    Bus::fake();

    $user = User::factory()->create([
        'email' => 'lockout-email@theralink.test',
        'phone' => '+96170111001',
    ]);

    app(NotifyAccountLockoutAction::class)->execute($user->fresh());

    Bus::assertDispatched(DispatchAccountLockoutNotificationJob::class, function (DispatchAccountLockoutNotificationJob $job) use ($user): bool {
        return $job->userId === (int) $user->id && $job->deliveryChannel === 'email';
    });
});

it('uses WhatsApp when the account has no email on file', function (): void {
    Bus::fake();

    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96170111002',
    ]);

    app(NotifyAccountLockoutAction::class)->execute($user->fresh());

    Bus::assertDispatched(DispatchAccountLockoutNotificationJob::class, function (DispatchAccountLockoutNotificationJob $job) use ($user): bool {
        return $job->userId === (int) $user->id
            && $job->deliveryChannel === 'whatsapp'
            && $job->phone === '+96170111002';
    });
});

it('returns retry-time messaging while the account remains temporarily locked', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE1,
        'locked_until' => now()->addMinutes(LoginAttemptService::LOCKOUT_STAGE1_MINUTES),
        'blocked_at' => null,
    ]);

    $response = postFailedLoginForLockout($user->email, 'wrong-while-locked');

    $response->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->get('email'))
        ->toBe([LoginAttemptService::temporaryLockMessage($user->locked_until)]);

    Notification::assertNothingSent();
});
