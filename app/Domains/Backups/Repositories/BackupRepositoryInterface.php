<?php

declare(strict_types=1);

namespace App\Domains\Backups\Repositories;

interface BackupRepositoryInterface
{
    /**
     * Upload a local encrypted backup file to R2 under backup/scheduled/.
     * Used ONLY by the scheduled backup path.
     *
     * @return string Absolute disk path key (e.g. backup/scheduled/theralink-backup-….sql.gz.gpg)
     */
    public function putScheduledBackup(string $localPath, string $filename): string;
}
