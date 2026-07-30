<?php

declare(strict_types=1);

namespace App\Domains\Backups\Repositories;

use App\Domains\Backups\Exceptions\BackupFailedException;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class BackupRepository implements BackupRepositoryInterface
{
    public function putScheduledBackup(string $localPath, string $filename): string
    {
        $diskPath = R2PathBuilder::backupPath($filename);

        $stream = fopen($localPath, 'rb');

        if ($stream === false) {
            throw new BackupFailedException('Could not open encrypted backup for R2 upload.');
        }

        try {
            $uploaded = Storage::disk('r2')->put($diskPath, $stream, 'private');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($uploaded !== true) {
            throw new BackupFailedException('R2 upload of scheduled backup returned false.');
        }

        if (! Storage::disk('r2')->exists($diskPath)) {
            throw new RuntimeException('Scheduled backup missing from R2 after upload.');
        }

        return $diskPath;
    }
}
