<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\AssessmentDictionary;

use App\Core\Support\ByteFormatter;
use App\Core\Support\EncryptedId;
use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Support\AssessmentCategoryKey;
use App\Domains\AssessmentDictionary\Support\AssessmentCategoryTree;
use App\Domains\AssessmentDictionary\Support\AssessmentFileType;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One document of the assessment dictionary. `category_key` is its category's stable `key`; `category_path` is the category names from the top down;
 * `extension` the lower-case file extension for the type icon; `previewable` a PDF or image the browser can show.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class AssessmentDocumentData extends Data
{
    /**
     * @param  list<string>  $categoryPath
     */
    public function __construct(
        public string $id,
        public string $categoryId,
        public string $categoryKey,
        public array $categoryPath,
        public string $title,
        public ?string $description,
        public string $fileName,
        public string $extension,
        public string $mimeType,
        public int $fileSize,
        public string $fileSizeLabel,
        public int $sortOrder,
        public bool $previewable,
        public ?string $updatedAt,
    ) {}

    public static function forFile(AssessmentFile $file, AssessmentCategoryTree $tree): self
    {
        $extension = strtolower(pathinfo($file->file_name, PATHINFO_EXTENSION) ?: pathinfo($file->file_path, PATHINFO_EXTENSION));

        return new self(
            id: EncryptedId::encode((int) $file->id),
            categoryId: EncryptedId::encode((int) $file->category_id),
            categoryKey: AssessmentCategoryKey::make((int) $file->category_id),
            categoryPath: $tree->path((int) $file->category_id),
            title: (string) $file->title,
            description: $file->description,
            fileName: (string) $file->file_name,
            extension: $extension,
            mimeType: (string) $file->mime_type,
            fileSize: (int) $file->file_size,
            fileSizeLabel: ByteFormatter::format((int) $file->file_size),
            sortOrder: (int) $file->sort_order,
            previewable: AssessmentFileType::previewable((string) $file->mime_type),
            updatedAt: $file->updated_at?->toIso8601String(),
        );
    }
}
