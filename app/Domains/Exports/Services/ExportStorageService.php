<?php

declare(strict_types=1);

namespace App\Domains\Exports\Services;

use App\Domains\Exports\Interface\Services\IExportStorageService;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\R2PathBuilder;
use DateTimeInterface;

final class ExportStorageService implements IExportStorageService
{
    public function put(int $userId, string $uuid, string $extension, string $contents): string
    {
        $path = R2PathBuilder::exportPath($userId, $uuid, $extension);

        PatientDocumentStorage::disk()->put($path, $contents, 'private');

        return $path;
    }

    public function delete(string $path): void
    {
        if ($path === '') {
            return;
        }

        if (PatientDocumentStorage::disk()->exists($path)) {
            PatientDocumentStorage::disk()->delete($path);
        }
    }

    public function temporaryDownloadUrl(string $path, string $fileName, ?DateTimeInterface $expiresAt = null): string
    {
        $normalized = PatientDocumentStorage::normalizePath($path);
        $expiresAt ??= now()->addMinutes(30);

        return PatientDocumentStorage::disk()->temporaryUrl(
            $normalized,
            $expiresAt,
            [
                'ResponseContentDisposition' => 'attachment; filename="'.addslashes($fileName).'"',
            ],
        );
    }
}
