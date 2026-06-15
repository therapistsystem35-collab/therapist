<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\System_Loggings\Events\LoginAccountBlocked;
use App\Domains\System_Loggings\Events\LoginAccountLocked;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

final class RecordLoginAuditLogs
{
    private const ACTION_LOGIN_SUCCESS = 'auth.login.success';

    private const ACTION_LOGIN_FAILED = 'auth.login.failed';

    private const ACTION_LOGIN_LOCKED = 'auth.login.locked';

    private const ACTION_LOGIN_BLOCKED = 'auth.login.blocked';

    public function handleLoginSuccess(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_LOGIN_SUCCESS,
            'entity_type' => User::class,
            'entity_id' => (int) $user->getKey(),
            'new_values' => [
                'email' => $user->email,
            ],
        ]));
    }

    public function handleLoginFailed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');

        if ($email === '') {
            return;
        }

        $entityId = null;

        if ($event->user instanceof User) {
            $entityId = (int) $event->user->getKey();
        } else {
            $resolvedUserId = User::query()->where('email', $email)->value('id');

            if ($resolvedUserId !== null) {
                $entityId = (int) $resolvedUserId;
            }
        }

        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_LOGIN_FAILED,
            'entity_type' => User::class,
            'entity_id' => $entityId,
            'new_values' => [
                'email' => $email,
            ],
        ]));
    }

    public function handleAccountLocked(LoginAccountLocked $event): void
    {
        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_LOGIN_LOCKED,
            'entity_type' => User::class,
            'entity_id' => $event->userId,
            'new_values' => [
                'email' => $event->email,
                'locked_until' => $event->lockedUntil->toIso8601String(),
                'lock_duration_minutes' => $event->lockDurationMinutes,
                'attempts' => $event->attempts,
            ],
        ]));
    }

    public function handleAccountBlocked(LoginAccountBlocked $event): void
    {
        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_LOGIN_BLOCKED,
            'entity_type' => User::class,
            'entity_id' => $event->userId,
            'new_values' => [
                'email' => $event->email,
                'attempts' => $event->attempts,
            ],
        ]));
    }

    /**
     * @return array{user_id: ?int, ip_address: ?string, user_agent: ?string}
     */
    private function requestContext(): array
    {
        return [
            'user_id' => Auth::id() !== null ? (int) Auth::id() : null,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ];
    }
}
