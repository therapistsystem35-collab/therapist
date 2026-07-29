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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class LoginAttemptService
{
    public const int MAX_ATTEMPTS_STAGE1 = 5;
    public const int PUBLIC_ATTEMPT_TTL_MINUTES = 30;
    public const int PUBLIC_BLOCK_TTL_DAYS = 30;

    public static function genericFailureMessage(): string
    {
        return (string) trans('auth.failed');
    }
    public const int MAX_ATTEMPTS_STAGE2 = 8;
    public const int MAX_ATTEMPTS_STAGE3 = 9;
    public const int LOCKOUT_STAGE1_MINUTES = 5;
    public const int LOCKOUT_STAGE2_MINUTES = 10;

    public static function blockedMessage(): string
    {
        return 'Too many attempts. Your account is blocked. Contact your administrator.';
    }

    public static function temporaryLockMessage(Carbon $lockedUntil): string
    {
        $secondsRemaining = max(1, now()->diffInSeconds($lockedUntil, false));
        $minutesRemaining = max(1, (int) ceil($secondsRemaining / 60));
        $unit = $minutesRemaining === 1 ? 'minute' : 'minutes';

        return "Too many attempts. Try again in {$minutesRemaining} {$unit}.";
    }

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
                return self::recordPublicFailedAttempt($login);
            }

            if ($user->blocked_at !== null) {
                self::syncPublicLockoutState(
                    $login,
                    blocked: true,
                    lockedUntil: null,
                    attempts: (int) $user->login_attempts,
                );

                return self::buildStatus(
                    blocked: true,
                    locked: true,
                    attempts: (int) $user->login_attempts,
                    lockedUntil: null,
                );
            }

            if ($user->locked_until !== null && $user->locked_until->isFuture()) {
                self::syncPublicLockoutState(
                    $login,
                    blocked: false,
                    lockedUntil: $user->locked_until,
                    attempts: (int) $user->login_attempts,
                );

                return self::buildStatus(
                    blocked: false,
                    locked: true,
                    attempts: (int) $user->login_attempts,
                    lockedUntil: $user->locked_until,
                );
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

                self::syncPublicLockoutState(
                    $login,
                    blocked: true,
                    lockedUntil: null,
                    attempts: self::MAX_ATTEMPTS_STAGE3,
                );

                return self::buildStatus(
                    blocked: true,
                    locked: true,
                    attempts: self::MAX_ATTEMPTS_STAGE3,
                    lockedUntil: null,
                );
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

                self::syncPublicLockoutState(
                    $login,
                    blocked: false,
                    lockedUntil: $user->locked_until,
                    attempts: (int) $user->login_attempts,
                );

                return self::buildStatus(
                    blocked: false,
                    locked: true,
                    attempts: (int) $user->login_attempts,
                    lockedUntil: $user->locked_until,
                );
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

                self::syncPublicLockoutState(
                    $login,
                    blocked: false,
                    lockedUntil: $user->locked_until,
                    attempts: (int) $user->login_attempts,
                );

                return self::buildStatus(
                    blocked: false,
                    locked: true,
                    attempts: (int) $user->login_attempts,
                    lockedUntil: $user->locked_until,
                );
            }

            $user->save();
            self::syncPublicLockoutState(
                $login,
                blocked: false,
                lockedUntil: null,
                attempts: (int) $user->login_attempts,
            );

            return self::buildStatus(
                blocked: false,
                locked: false,
                attempts: (int) $user->login_attempts,
                lockedUntil: null,
            );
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

            self::clearPublicLockout($login);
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
                return self::publicLockoutStatus($login);
            }

            if ($user->blocked_at !== null) {
                self::syncPublicLockoutState(
                    $login,
                    blocked: true,
                    lockedUntil: null,
                    attempts: (int) $user->login_attempts,
                );

                return self::buildStatus(
                    blocked: true,
                    locked: true,
                    attempts: (int) $user->login_attempts,
                    lockedUntil: null,
                );
            }

            if ($user->locked_until !== null && $user->locked_until->isFuture()) {
                self::syncPublicLockoutState(
                    $login,
                    blocked: false,
                    lockedUntil: $user->locked_until,
                    attempts: (int) $user->login_attempts,
                );

                return self::buildStatus(
                    blocked: false,
                    locked: true,
                    attempts: (int) $user->login_attempts,
                    lockedUntil: $user->locked_until,
                );
            }

            if ($user->locked_until !== null && $user->locked_until->isPast()) {
                $user->locked_until = null;
                $user->login_attempts = 0;
                $user->save();
                self::clearPublicLockout($login);

                return self::buildStatus(
                    blocked: false,
                    locked: false,
                    attempts: 0,
                    lockedUntil: null,
                );
            }

            $publicStatus = self::publicLockoutStatus($login);

            if ($publicStatus['locked'] === true) {
                return $publicStatus;
            }

            return self::buildStatus(
                blocked: false,
                locked: false,
                attempts: (int) $user->login_attempts,
                lockedUntil: null,
            );
        });
    }

    public static function flashDataForStatus(array $status): ?array
    {
        if (($status['locked'] ?? false) !== true) {
            return null;
        }

        /** @var ?Carbon $lockedUntil */
        $lockedUntil = $status['locked_until'] ?? null;
        $secondsRemaining = $lockedUntil instanceof Carbon
            ? max(1, now()->diffInSeconds($lockedUntil, false))
            : 0;

        return [
            'blocked' => (bool) ($status['blocked'] ?? false),
            'seconds_remaining' => $secondsRemaining,
            'locked_until' => $lockedUntil?->toIso8601String(),
            'message' => (string) ($status['message'] ?? self::genericFailureMessage()),
        ];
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

    private static function recordPublicFailedAttempt(string $login): array
    {
        $currentState = self::readPublicLockoutState($login);

        if ($currentState !== null && ($currentState['blocked'] || $currentState['locked_until']?->isFuture())) {
            return self::buildStatus(
                blocked: (bool) $currentState['blocked'],
                locked: true,
                attempts: (int) $currentState['attempts'],
                lockedUntil: $currentState['locked_until'],
            );
        }

        $attempts = (($currentState['attempts'] ?? 0) + 1);
        $lockedUntil = null;
        $blocked = false;

        if ($attempts >= self::MAX_ATTEMPTS_STAGE3) {
            $blocked = true;
        } elseif ($attempts >= self::MAX_ATTEMPTS_STAGE2) {
            $lockedUntil = now()->addMinutes(self::LOCKOUT_STAGE2_MINUTES);
        } elseif ($attempts >= self::MAX_ATTEMPTS_STAGE1) {
            $lockedUntil = now()->addMinutes(self::LOCKOUT_STAGE1_MINUTES);
        }

        self::syncPublicLockoutState(
            $login,
            blocked: $blocked,
            lockedUntil: $lockedUntil,
            attempts: $attempts,
        );

        return self::buildStatus(
            blocked: $blocked,
            locked: $blocked || $lockedUntil instanceof Carbon,
            attempts: $attempts,
            lockedUntil: $lockedUntil,
        );
    }

    private static function publicLockoutStatus(string $login): array
    {
        $state = self::readPublicLockoutState($login);

        if ($state === null) {
            return self::buildStatus(
                blocked: false,
                locked: false,
                attempts: 0,
                lockedUntil: null,
            );
        }

        $isLocked = $state['blocked'] || $state['locked_until']?->isFuture() === true;

        return self::buildStatus(
            blocked: (bool) $state['blocked'],
            locked: $isLocked,
            attempts: (int) $state['attempts'],
            lockedUntil: $state['locked_until'],
        );
    }

    /**
     * @return array{attempts:int, blocked:bool, locked_until:?Carbon}|null
     */
    private static function readPublicLockoutState(string $login): ?array
    {
        $key = self::publicLockoutKey($login);

        if ($key === null) {
            return null;
        }

        $state = Cache::get($key);

        if (! is_array($state)) {
            return null;
        }

        $lockedUntil = isset($state['locked_until']) && is_string($state['locked_until'])
            ? Carbon::parse($state['locked_until'])
            : null;

        if ($lockedUntil !== null && $lockedUntil->isPast()) {
            Cache::forget($key);

            return null;
        }

        return [
            'attempts' => (int) ($state['attempts'] ?? 0),
            'blocked' => (bool) ($state['blocked'] ?? false),
            'locked_until' => $lockedUntil,
        ];
    }

    private static function syncPublicLockoutState(string $login, bool $blocked, ?Carbon $lockedUntil, int $attempts): void
    {
        $key = self::publicLockoutKey($login);

        if ($key === null) {
            return;
        }

        if (! $blocked && $lockedUntil === null && $attempts <= 0) {
            Cache::forget($key);

            return;
        }

        $ttl = $blocked
            ? now()->addDays(self::PUBLIC_BLOCK_TTL_DAYS)
            : ($lockedUntil ?? now()->addMinutes(self::PUBLIC_ATTEMPT_TTL_MINUTES));

        Cache::put($key, [
            'attempts' => $attempts,
            'blocked' => $blocked,
            'locked_until' => $lockedUntil?->toIso8601String(),
        ], $ttl);
    }

    private static function clearPublicLockout(string $login): void
    {
        $key = self::publicLockoutKey($login);

        if ($key !== null) {
            Cache::forget($key);
        }
    }

    private static function publicLockoutKey(string $login): ?string
    {
        $normalized = self::normalizeLogin($login);

        if ($normalized === null) {
            return null;
        }

        return 'public-login-lockout:'.$normalized;
    }

    private static function normalizeLogin(string $login): ?string
    {
        $input = trim($login);

        if ($input === '') {
            return null;
        }

        $isPhone = (bool) preg_match('/^\+?[\d\s\-]{7,20}$/', $input);

        if ($isPhone) {
            $digits = preg_replace('/[^\d+]/', '', $input);

            return $digits !== '' ? $digits : null;
        }

        return mb_strtolower($input);
    }

    /**
     * @return array{
     *     blocked: bool,
     *     locked: bool,
     *     locked_until: ?Carbon,
     *     attempts: int,
     *     message: string
     * }
     */
    private static function buildStatus(bool $blocked, bool $locked, int $attempts, ?Carbon $lockedUntil): array
    {
        $message = self::genericFailureMessage();

        if ($blocked) {
            $message = self::blockedMessage();
        } elseif ($locked && $lockedUntil instanceof Carbon) {
            $message = self::temporaryLockMessage($lockedUntil);
        }

        return [
            'blocked' => $blocked,
            'locked' => $locked,
            'attempts' => $attempts,
            'locked_until' => $lockedUntil,
            'message' => $message,
        ];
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
