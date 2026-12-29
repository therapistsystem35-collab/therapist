<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\PatientDocument;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A document uploaded to the patient's history (not to a case). */
#[MapOutputName(SnakeCaseMapper::class)]
final class MedicalDocumentData extends Data
{
    public function __construct(
        public string $id,
        public string $fileName,
        /** The file name without its extension. */
        public string $stem,
        public ?string $category,
        public ?string $fileType,
        public string $size,
        public ?string $date,
    ) {}

    public static function forRow(PatientDocument $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            fileName: (string) $row->file_name,
            stem: pathinfo((string) $row->file_name, PATHINFO_FILENAME),
            category: $row->category,
            fileType: $row->file_type,
            size: $row->displayFileSize(),
            date: $row->created_at?->format(DisplayDate::PADDED),
        );
    }
}
