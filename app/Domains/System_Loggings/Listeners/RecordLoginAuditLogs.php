<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\System_Loggings\Events\LoginAccountBlocked;
use App\Domains\System_Loggings\Events\LoginAccountLocked;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

final class RecordLoginAuditLogs
{
    private const ACTION_LOGIN_FAILED = 'auth.login.failed';

    private const ACTION_LOGIN_LOCKED = 'auth.login.locked';

    private const ACTION_LOGIN_BLOCKED = 'auth.login.blocked';

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handleLoginFailed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');

        if ($email === '') {
            return;
        }

        $entityId = null;
        $target = null;

        if ($event->user instanceof User) {
            $entityId = (int) $event->user->getKey();
            $target = $event->user;
        } else {
            $resolvedUser = User::query()->where('email', $email)->first();

            if ($resolvedUser !== null) {
                $entityId = (int) $resolvedUser->getKey();
                $target = $resolvedUser;
            }
        }

        $this->auditLogService->log(
            self::ACTION_LOGIN_FAILED,
            $target,
            $this->actorId(),
            [],
            ['email' => $email],
        );
    }

    public function handleAccountLocked(LoginAccountLocked $event): void
    {
        $target = User::query()->find($event->userId);

        $this->auditLogService->log(
            self::ACTION_LOGIN_LOCKED,
            $target,
            $this->actorId(),
            [],
            [
                'email' => $event->email,
                'locked_until' => $event->lockedUntil->toIso8601String(),
                'lock_duration_minutes' => $event->lockDurationMinutes,
                'attempts' => $event->attempts,
            ],
        );
    }

    public function handleAccountBlocked(LoginAccountBlocked $event): void
    {
        $target = User::query()->find($event->userId);

        $this->auditLogService->log(
            self::ACTION_LOGIN_BLOCKED,
            $target,
            $this->actorId(),
            [],
            [
                'email' => $event->email,
                'attempts' => $event->attempts,
            ],
        );
    }

    private function actorId(): ?int
    {
        return Auth::id() !== null ? (int) Auth::id() : null;
    }
}
