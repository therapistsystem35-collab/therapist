<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

use Illuminate\Http\UploadedFile;

/**
 * Used by the file-aware upload path: the action receives the raw
 * UploadedFile (or TemporaryUploadedFile during a Livewire round-trip,
 * which inherits from UploadedFile) and owns the Storage I/O itself
 * so that file I/O is not duplicated across every caller. Callers
 * stay agnostic of the storage disk and URL composition.
 */
final class UploadInjuryDocumentFileData
{
    public function __construct(
        public readonly int $injuryId,
        public readonly int $uploadedBy,
        public readonly UploadedFile $file,
        public readonly ?string $category,
    ) {}
}
