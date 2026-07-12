<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Core\Auth\Actions\NotifyAccountLockoutAction;
use App\Domains\Notifications\Models\Notification;
use App\Domains\System_Loggings\Events\LoginAccountBlocked;
use App\Domains\System_Loggings\Events\LoginAccountLocked;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Core\Logging\LogRedactor;
use Illuminate\Support\Facades\Log;

class LoginAttemptService
{
    public const int MAX_ATTEMPTS_STAGE1 = 5;

    public static function genericFailureMessage(): string
    {
        return (string) trans('auth.failed');
    }
    public const int MAX_ATTEMPTS_STAGE2 = 8;
    public const int MAX_ATTEMPTS_STAGE3 = 9;
    public const int LOCKOUT_STAGE1_MINUTES = 5;
    public const int LOCKOUT_STAGE2_MINUTES = 10;

    /**
     * Record a failed login attempt and return account lock/block status.
     *
     * The $login argument is whatever the user submitted (email or phone).
     *
     * @return array{
     *     blocked: bool,
     *     locked: bool,
     *     locked_until: ?Carbon,
     *     attempts: int,
     *     message: string
     * }
     */
    public static function recordFailedAttempt(string $login): array
    {
        return DB::transaction(function () use ($login): array {
            $user = self::resolveAndLockUser($login);

            if (! $user) {
                return [
                    'blocked' => false,
                    'locked' => false,
                    'attempts' => 0,
                    'locked_until' => null,
                    'message' => self::genericFailureMessage(),
                ];
            }

            if ($user->blocked_at !== null) {
                return [
                    'blocked' => true,
                    'locked' => false,
                    'attempts' => (int) $user->login_attempts,
                    'locked_until' => null,
                    'message' => self::genericFailureMessage(),
                ];
            }

            $user->login_attempts = ((int) $user->login_attempts) + 1;

            if ($user->login_attempts >= self::MAX_ATTEMPTS_STAGE3) {
                $user->blocked_at = now();
                $user->is_active = false;
                $user->save();

                $adminUser = User::query()->where('role', 'admin')->first();
                if ($adminUser) {
                    Notification::query()->create([
                        'from_user_id' => $adminUser->id,
                        'to_user_id' => $adminUser->id,
                        'title' => 'Account Blocked',
                        'message' => 'Therapist account '.self::auditIdentity($user).' has been blocked after too many failed login attempts.',
                        'type' => 'security',
                        'severity' => 'danger',
                        'status' => 'unread',
                    ]);
                }

                LoginAccountBlocked::dispatch(
                    (int) $user->getKey(),
                    self::auditIdentity($user),
                    self::MAX_ATTEMPTS_STAGE3,
                );

                Log::error('Auth: account permanently blocked', [
                    'user_id' => (int) $user->getKey(),
                    'masked_contact' => LogRedactor::maskContact(self::auditIdentity($user)),
                    'ip' => request()->ip(),
                ]);

                return [
                    'blocked' => true,
                    'locked' => false,
                    'attempts' => self::MAX_ATTEMPTS_STAGE3,
                    'locked_until' => null,
                    'message' => self::genericFailureMessage(),
                ];
            }

            if ($user->login_attempts >= self::MAX_ATTEMPTS_STAGE2) {
                $user->locked_until = now()->addMinutes(self::LOCKOUT_STAGE2_MINUTES);
                $user->save();

                $adminUser = User::query()->where('role', 'admin')->first();
                if ($adminUser) {
                    Notification::query()->create([
                        'from_user_id' => $adminUser->id,
                        'to_user_id' => $adminUser->id,
                        'title' => 'Account Locked — Repeated Attempts',
                        'message' => 'User '.self::auditIdentity($user).' has been locked for '.self::LOCKOUT_STAGE2_MINUTES.' minutes after '.self::MAX_ATTEMPTS_STAGE2.' failed login attempts.',
                        'type' => 'security',
                        'severity' => 'danger',
                        'status' => 'unread',
                    ]);
                }

                LoginAccountLocked::dispatch(
                    (int) $user->getKey(),
                    self::auditIdentity($user),
                    $user->locked_until,
                    self::LOCKOUT_STAGE2_MINUTES,
                    (int) $user->login_attempts,
                );

                if ($user->login_attempts === self::MAX_ATTEMPTS_STAGE2) {
                    app(NotifyAccountLockoutAction::class)->execute($user);
                }

                return [
                    'blocked' => false,
                    'locked' => true,
                    'attempts' => (int) $user->login_attempts,
                    'locked_until' => $user->locked_until,
                    'message' => self::genericFailureMessage(),
                ];
            }

            if ($user->login_attempts >= self::MAX_ATTEMPTS_STAGE1) {
                $user->locked_until = now()->addMinutes(self::LOCKOUT_STAGE1_MINUTES);
                $user->save();

                $adminUser = User::query()->where('role', 'admin')->first();
                if ($adminUser) {
                    Notification::query()->create([
                        'from_user_id' => $adminUser->id,
                        'to_user_id' => $adminUser->id,
                        'title' => 'Account Temporarily Locked',
                        'message' => 'User '.self::auditIdentity($user).' has been locked for '.self::LOCKOUT_STAGE1_MINUTES.' minutes after '.self::MAX_ATTEMPTS_STAGE1.' failed login attempts.',
                        'type' => 'security',
                        'severity' => 'danger',
                        'status' => 'unread',
                    ]);
                }

                LoginAccountLocked::dispatch(
                    (int) $user->getKey(),
                    self::auditIdentity($user),
                    $user->locked_until,
                    self::LOCKOUT_STAGE1_MINUTES,
                    (int) $user->login_attempts,
                );

                if ($user->login_attempts === self::MAX_ATTEMPTS_STAGE1) {
                    app(NotifyAccountLockoutAction::class)->execute($user);
                }

                return [
                    'blocked' => false,
                    'locked' => true,
                    'attempts' => (int) $user->login_attempts,
                    'locked_until' => $user->locked_until,
                    'message' => self::genericFailureMessage(),
                ];
            }

            $user->save();

            return [
                'blocked' => false,
                'locked' => false,
                'attempts' => (int) $user->login_attempts,
                'locked_until' => null,
                'message' => self::genericFailureMessage(),
            ];
        });
    }

    /**
     * Reset login attempts and temporary lock state for the user.
     */
    public static function resetAttempts(string $login): void
    {
        DB::transaction(function () use ($login): void {
            $user = self::resolveAndLockUser($login);

            if (! $user) {
                return;
            }

            $user->login_attempts = 0;
            $user->locked_until = null;
            $user->save();
        });
    }

    /**
     * Determine whether an account is currently locked or blocked.
     *
     * @return array{
     *     locked: bool,
     *     blocked: bool,
     *     message?: string,
     *     locked_until?: ?Carbon
     * }
     */
    public static function isLocked(string $login): array
    {
        return DB::transaction(function () use ($login): array {
            $user = self::resolveAndLockUser($login);

            if (! $user) {
                return ['locked' => false, 'blocked' => false];
            }

            if ($user->blocked_at !== null) {
                return [
                    'locked' => true,
                    'blocked' => true,
                    'message' => self::genericFailureMessage(),
                    'locked_until' => null,
                ];
            }

            if ($user->locked_until !== null && $user->locked_until->isFuture()) {
                return [
                    'locked' => true,
                    'blocked' => false,
                    'message' => self::genericFailureMessage(),
                    'locked_until' => $user->locked_until,
                ];
            }

            if ($user->locked_until !== null && $user->locked_until->isPast()) {
                $user->locked_until = null;
                $user->login_attempts = 0;
                $user->save();

                return ['locked' => false, 'blocked' => false];
            }

            return ['locked' => false, 'blocked' => false];
        });
    }

    /**
     * Resolve the authenticatable user for an email or phone login identifier
     * and lock the row for update (must be called inside a transaction).
     */
    private static function resolveAndLockUser(string $login): ?User
    {
        $resolved = self::resolveUser($login);

        if ($resolved === null) {
            return null;
        }

        return User::query()
            ->whereKey($resolved->getKey())
            ->lockForUpdate()
            ->first();
    }

    /**
     * Mirror Fortify authenticateUsing credential detection (email vs phone).
     */
    private static function resolveUser(string $login): ?User
    {
        $input = trim($login);

        if ($input === '') {
            return null;
        }

        $isPhone = (bool) preg_match('/^\+?[\d\s\-]{7,20}$/', $input);

        return $isPhone
            ? UserCredentialGuard::findAuthenticatableByPhone($input)
            : UserCredentialGuard::findAuthenticatableByEmail($input);
    }

    /**
     * Stable non-null identity for audit/notification payloads (patients may lack email).
     */
    private static function auditIdentity(User $user): string
    {
        if (filled($user->email)) {
            return (string) $user->email;
        }

        if (filled($user->phone)) {
            return (string) $user->phone;
        }

        return 'user:'.$user->getKey();
    }

    /**
     * Prefer email, then phone, for post-auth lock/reset calls on a resolved user.
     */
    public static function loginKeyForUser(User $user): string
    {
        if (filled($user->email)) {
            return (string) $user->email;
        }

        if (filled($user->phone)) {
            return (string) $user->phone;
        }

        return '';
    }
}
