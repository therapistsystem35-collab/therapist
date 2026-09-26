<?php

declare(strict_types=1);

namespace App\Core\Storage\Actions;

use Illuminate\Support\Facades\Storage;

/**
 * Age-scoped cleanup of Livewire temporary uploads (one directory level).
 * Avoids Storage::allFiles() materializing an unbounded tree.
 */
final class CleanLivewireTemporaryUploadsAction
{
    public const string DIRECTORY = 'livewire-tmp';

    public const int MAX_AGE_HOURS = 24;

    public const int MAX_DELETES_PER_RUN = 2000;

    public function execute(): int
    {
        $diskName = (string) config('livewire.temporary_file_upload.disk', 'local');
        $disk = Storage::disk($diskName);
        $cutoff = now()->subHours(self::MAX_AGE_HOURS)->timestamp;
        $deleted = 0;

        foreach ($disk->files(self::DIRECTORY) as $file) {
            if ($deleted >= self::MAX_DELETES_PER_RUN) {
                break;
            }

            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}
