<?php

declare(strict_types=1);

namespace App\Domains\Backups\Actions;

use App\Domains\Backups\DTO\BackupResultDTO;
use App\Domains\Backups\Repositories\BackupRepository;
use App\Domains\Backups\Services\DatabaseDumpService;
use App\Domains\System_Loggings\Services\AuditLogService;

final class CreateScheduledDatabaseBackupAction
{
    public function __construct(
        private readonly DatabaseDumpService $dumpService,
        private readonly BackupRepository $backupRepository,
        private readonly AuditLogService $auditLogService,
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
