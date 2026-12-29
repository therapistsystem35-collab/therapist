<?php

declare(strict_types=1);

namespace App\Core\Backup\Console;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Backup\Actions\CreateScheduledDatabaseBackupAction;
use App\Core\Logging\LogRedactor;
use App\Domains\Notifications\Events\System\BackupFailed;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RunDatabaseBackupCommand extends Command
{
    protected $signature = 'theralink:backup-database';

    protected $description = 'Create an encrypted PostgreSQL dump and upload it to R2 (scheduled backups only)';

    public function __construct(
        private readonly CreateScheduledDatabaseBackupAction $createScheduledBackupAction,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $result = $this->createScheduledBackupAction->execute();

            $this->info("Scheduled backup uploaded: {$result->diskPath} ({$result->sizeBytes} bytes)");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $reason = LogRedactor::maskSensitiveSubstrings($exception->getMessage());

            try {
                $this->auditLogService->log(
                    AuditAction::SystemBackupFailed,
                    null,
                    null,
                    [],
                    [
                        'exception_class' => $exception::class,
                        'error' => $reason,
                        'type' => 'scheduled',
                    ],
                    'database_backup',
                    null,
                );
            } catch (Throwable) {
                // Audit failure must not replace the original backup failure.
            }

            try {
                $adminId = $this->firstAdminUserId();

                if ($adminId !== null) {
                    $this->notificationService->notify(new BackupFailed(
                        adminUserId: $adminId,
                        fromUserId: $adminId,
                        reason: $reason,
                    ));
                }
            } catch (Throwable $notificationException) {
                Log::error('Scheduled backup: could not send failure notification.', [
                    'error' => LogRedactor::maskSensitiveSubstrings($notificationException->getMessage()),
                ]);
            }

            Log::error('Scheduled database backup failed.', [
                'exception_class' => $exception::class,
                'error' => $reason,
            ]);

            $this->error("Scheduled backup failed: {$reason}");

            return self::FAILURE;
        }
    }

    private function firstAdminUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
