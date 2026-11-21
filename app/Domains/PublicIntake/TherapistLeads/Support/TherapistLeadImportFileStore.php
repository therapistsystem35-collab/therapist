<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps an uploaded lead file on the server between the preview and the confirmation, so the
 * import re-reads the same file instead of trusting anything the client sends back. Files are
 * scoped to the admin who uploaded them and are removed once imported or replaced.
 */
final class TherapistLeadImportFileStore
{
    private const string DISK = 'local';

    private const string DIRECTORY = 'lead-imports';

    /**
     * @return array{token: string, path: string}
     */
    public function put(int $adminId, UploadedFile $file): array
    {
        $this->forgetAll($adminId);

        $token = Str::random(40);
        Storage::disk(self::DISK)->putFileAs(self::DIRECTORY.'/'.$adminId, $file, $token.'.xlsx');

        return ['token' => $token, 'path' => $this->absolutePath($adminId, $token)];
    }

    public function path(int $adminId, string $token): ?string
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        return Storage::disk(self::DISK)->exists($this->relativePath($adminId, $token))
            ? $this->absolutePath($adminId, $token)
            : null;
    }

    public function forget(int $adminId, string $token): void
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1) {
            Storage::disk(self::DISK)->delete($this->relativePath($adminId, $token));
        }
    }

    private function forgetAll(int $adminId): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::DIRECTORY.'/'.$adminId);
    }

    private function relativePath(int $adminId, string $token): string
    {
        return self::DIRECTORY.'/'.$adminId.'/'.$token.'.xlsx';
    }

    private function absolutePath(int $adminId, string $token): string
    {
        return Storage::disk(self::DISK)->path($this->relativePath($adminId, $token));
    }
}
