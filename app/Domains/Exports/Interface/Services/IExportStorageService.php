<?php

declare(strict_types=1);

namespace App\Domains\Exports\Interface\Services;

use DateTimeInterface;

interface IExportStorageService
{
    public function put(int $userId, string $uuid, string $extension, string $contents): string;

    public function delete(string $path): void;

    public function temporaryDownloadUrl(string $path, string $fileName, ?DateTimeInterface $expiresAt = null): string;
}
