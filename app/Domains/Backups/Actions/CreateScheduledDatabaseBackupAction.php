<?php

declare(strict_types=1);

namespace App\Domains\Backups\Actions;

use App\Domains\Backups\DTOs\BackupResultDTO;
use App\Domains\Backups\Repositories\BackupRepositoryInterface;
use App\Domains\Backups\Services\DatabaseDumpServiceInterface;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class CreateScheduledDatabaseBackupAction
{
    public function __construct(
        private readonly DatabaseDumpServiceInterface $dumpService,
        private readonly BackupRepositoryInterface $backupRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(?\DateTimeInterface $date = null): BackupResultDTO
    {
        $day = $date ?? now();
        $filename = 'theralink-backup-'.$day->format('Y-m-d').'.sql.gz.gpg';
        $localPath = null;

        try {
            $localPath = $this->dumpService->createEncryptedDump();
            $sizeBytes = (int) filesize($localPath);
            $diskPath = $this->backupRepository->putScheduledBackup($localPath, $filename);

            $result = new BackupResultDTO(
                filename: $filename,
                sizeBytes: $sizeBytes,
                localPath: null,
                diskPath: $diskPath,
                type: 'scheduled',
            );

            $this->auditLogService->log(
                'system.backup_completed',
                null,
                null,
                [],
                [
                    'filename' => $filename,
                    'disk_path' => $diskPath,
                    'size_bytes' => $sizeBytes,
                    'type' => 'scheduled',
                ],
                'database_backup',
                null,
            );

            return $result;
        } finally {
            if (is_string($localPath) && $localPath !== '' && is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }
}
