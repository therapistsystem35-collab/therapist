<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Logging\LogRedactor;
use App\Domains\System_Loggings\Events\LoginAccountBlocked;
use App\Domains\System_Loggings\Events\LoginAccountLocked;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Failed;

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

        $lockStatus = LoginAttemptService::isLocked($email);

        if (($lockStatus['locked'] ?? false) === true) {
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
            null,
            [],
            ['login_identifier_masked' => LogRedactor::maskContact($email)],
        );
    }

    public function handleAccountLocked(LoginAccountLocked $event): void
    {
        $target = User::query()->find($event->userId);

        $this->auditLogService->log(
            self::ACTION_LOGIN_LOCKED,
            $target,
            null,
            [],
            [
                'login_identifier_masked' => LogRedactor::maskContact($event->email),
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
            null,
            [],
            [
                'login_identifier_masked' => LogRedactor::maskContact($event->email),
                'attempts' => $event->attempts,
            ],
        );
    }

}
