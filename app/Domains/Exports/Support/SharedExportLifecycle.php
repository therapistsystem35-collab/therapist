<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Shared generate lifecycle shell: Generating → R2 put → Ready + TTL.
 * Panel Actions keep their producers (typed file vs bulk ZIP).
 */
final class SharedExportLifecycle
{
    public const int RETENTION_HOURS = 48;

    /**
     * @param  array<string, mixed>  $extra
     */
    public function markGenerating(Model $request, array $extra = []): void
    {
        $request->forceFill([
            'status' => TherapistExportStatus::Generating,
            ...$extra,
        ])->save();
    }

    public function putPrivateObject(string $r2Path, mixed $contents): void
    {
        PatientDocumentStorage::disk()->put($r2Path, $contents, 'private');
    }

    /**
     * Upload a local file via stream, then delete the local path.
     */
    public function putPrivateLocalFile(string $r2Path, string $localPath): void
    {
        try {
            $stream = fopen($localPath, 'r');

            if ($stream === false) {
                throw new RuntimeException('Could not open generated export file for upload.');
            }

            $this->putPrivateObject($r2Path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            @unlink($localPath);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function markReady(Model $request, string $r2Path, array $extra = []): void
    {
        $request->forceFill([
            'status' => TherapistExportStatus::Ready,
            'generated_at' => now(),
            'expires_at' => now()->addHours(self::RETENTION_HOURS),
            'r2_path' => $r2Path,
            ...$extra,
        ])->save();
    }

    /**
     * Put bytes then mark Ready (physio typed exports).
     *
     * @param  array<string, mixed>  $extra
     */
    public function completeWithContents(Model $request, string $r2Path, mixed $contents, array $extra = []): void
    {
        $this->putPrivateObject($r2Path, $contents);
        $this->markReady($request, $r2Path, $extra);
    }

    /**
     * Stream a local file then mark Ready (therapist ZIP exports).
     *
     * @param  array<string, mixed>  $extra
     */
    public function completeWithLocalFile(Model $request, string $r2Path, string $localPath, array $extra = []): void
    {
        $this->putPrivateLocalFile($r2Path, $localPath);
        $this->markReady($request, $r2Path, $extra);
    }
}
