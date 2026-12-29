<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One file of the documents modal (a general or a case file; not the medical history documents). */
#[MapOutputName(SnakeCaseMapper::class)]
final class ProfileFileData extends Data
{
    public function __construct(
        public string $id,
        public string $kind,
        public string $name,
        public ?string $category,
        public string $size,
        public string $date,
        public bool $canDelete,
    ) {}

    /** @param  array<string, mixed>  $file  a file of PatientDocumentsService::forPatient() */
    public static function forFile(array $file): self
    {
        return new self(
            id: EncryptedId::encode((int) $file['id']),
            kind: (string) $file['kind'],
            name: (string) $file['name'],
            category: $file['category'] === null ? null : (string) $file['category'],
            size: (string) $file['size'],
            date: (string) $file['date'],
            canDelete: (bool) $file['can_delete'],
        );
    }
}
