<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A file attached to an exercise, with a short-lived link (inline for an image, a download otherwise). */
#[MapOutputName(SnakeCaseMapper::class)]
final class ExerciseDocumentData extends Data
{
    public function __construct(
        public string $id,
        public string $url,
        public string $fileName,
        public string $fileType,
        public string $fileSize,
        /** image, pdf or another category */
        public string $category,
        public bool $isImage,
        public bool $isPdf,
    ) {}

    public static function forDocument(ExerciseDocument $document): self
    {
        $category = $document->resolvedCategory();

        return new self(
            id: EncryptedId::encode((int) $document->id),
            url: app(ExerciseDocumentService::class)->temporaryUrl($document, $category !== 'image'),
            fileName: (string) ($document->file_name ?? 'Attachment'),
            fileType: (string) $document->file_type,
            fileSize: (string) ($document->formatted_file_size ?? ''),
            category: $category,
            isImage: $category === 'image',
            isPdf: $category === 'pdf',
        );
    }
}
