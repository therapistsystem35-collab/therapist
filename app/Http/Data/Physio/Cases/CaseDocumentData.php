<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Spa\DocumentTablePreview;
use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\InjuryDocument;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A file uploaded to a case, with the shortened name and category the table shows. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseDocumentData extends Data
{
    public function __construct(
        public string $id,
        public string $fileName,
        public string $fileNamePreview,
        public bool $fileNameTruncated,
        public ?string $category,
        public ?string $categoryPreview,
        public bool $categoryTruncated,
        /** The extension in capitals, or — */
        public string $fileType,
        public string $size,
        public string $date,
    ) {}

    public static function forDocument(InjuryDocument $document): self
    {
        $name = (string) ($document->file_name ?? '');
        $category = $document->category;
        $extension = (string) ($document->file_type ?: pathinfo($name, PATHINFO_EXTENSION));

        return new self(
            id: EncryptedId::encode((int) $document->id),
            fileName: $name !== '' ? $name : 'Document',
            fileNamePreview: DocumentTablePreview::fileName($name),
            fileNameTruncated: DocumentTablePreview::isFileNameTruncated($name),
            category: filled($category) ? (string) $category : null,
            categoryPreview: filled($category) ? DocumentTablePreview::category((string) $category) : null,
            categoryTruncated: DocumentTablePreview::isCategoryTruncated(is_string($category) ? $category : null),
            fileType: $extension !== '' ? strtoupper($extension) : '—',
            size: $document->displayFileSize(),
            date: $document->created_at?->format(DisplayDate::PADDED) ?? '',
        );
    }
}
