<?php

declare(strict_types=1);

namespace App\Domains\Backups\Services;

use App\Domains\Backups\Exceptions\BackupFailedException;

interface DatabaseDumpServiceInterface
{
    /**
     * Run pg_dump | gzip | gpg --symmetric and write an encrypted file to a
     * private temp path. Caller owns cleanup (delete in finally).
     *
     * @throws BackupFailedException
     */
    public function createEncryptedDump(): string;
}
