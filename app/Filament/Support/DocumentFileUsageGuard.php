<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domains\Storage\Models\FileUsage;

/**
 * Shared FileUsage delete authorization for patient- and case-document deletes.
 *
 * Callers still own model-level authorize (Patient / Injury) and the delete Action.
 */
final class DocumentFileUsageGuard
{
    /**
     * @param  callable(string, mixed): void  $authorize  Livewire/Filament authorize callback
     */
    public static function authorizeDeleteIfPresent(string $filePath, callable $authorize): void
    {
        if ($filePath === '') {
            return;
        }

        $fileUsage = FileUsage::query()->where('file_path', $filePath)->first();
        if ($fileUsage instanceof FileUsage) {
            $authorize('delete', $fileUsage);
        }
    }
}
