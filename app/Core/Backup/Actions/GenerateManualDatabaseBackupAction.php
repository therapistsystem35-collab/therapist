<?php

declare(strict_types=1);

namespace App\Core\Backup\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Backup\Services\DatabaseDumpService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manual backup path: dump → encrypt → stream to browser. Never touches R2 /
 * BackupRepository — structurally separate from the scheduled upload flow.
 */
final class GenerateManualDatabaseBackupAction
{
    public function __construct(
        private readonly DatabaseDumpService $dumpService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(int $adminUserId, ?\DateTimeInterface $at = null): StreamedResponse
    {
        $moment = $at ?? now();
        $filename = 'theralink-backup-manual-'.$moment->format('Y-m-d_His').'.sql.gz.gpg';
        $localPath = $this->dumpService->createEncryptedDump();
        $sizeBytes = (int) filesize($localPath);

        $auditLogService = $this->auditLogService;

        return response()->streamDownload(
            static function () use ($localPath, $filename, $sizeBytes, $adminUserId, $auditLogService): void {
                try {
                    $handle = fopen($localPath, 'rb');

                    if ($handle === false) {
                        return;
                    }

                    try {
                        fpassthru($handle);
                    } finally {
                        fclose($handle);
                    }

                    $auditLogService->log(
                        AuditAction::SystemBackupManualDownloaded,
                        null,
                        $adminUserId,
                        [],
                        [
                            'filename' => $filename,
                            'size_bytes' => $sizeBytes,
                            'type' => 'manual',
                        ],
                        'database_backup',
                        null,
                    );
                } finally {
                    if (is_file($localPath)) {
                        @unlink($localPath);
                    }
                }
            },
            $filename,
            [
                'Content-Type' => 'application/octet-stream',
            ],
        );
    }
}
