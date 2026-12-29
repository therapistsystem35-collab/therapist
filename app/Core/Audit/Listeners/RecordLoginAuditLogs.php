<?php

declare(strict_types=1);

namespace App\Core\Audit\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Events\LoginAccountBlocked;
use App\Core\Audit\Events\LoginAccountLocked;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Logging\LogRedactor;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Failed;

final class RecordLoginAuditLogs
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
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
            AuditAction::AuthLoginFailed,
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
            AuditAction::AuthLoginLocked,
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
            AuditAction::AuthLoginBlocked,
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
