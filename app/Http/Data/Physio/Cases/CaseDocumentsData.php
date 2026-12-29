<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET …/cases/{case}/documents: the case's files, and the answer of an upload or delete. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseDocumentsData extends Data
{
    /**
     * @param  list<CaseDocumentData>  $documents
     */
    public function __construct(
        public string $patientId,
        public string $patientName,
        public string $caseId,
        public string $title,
        public bool $closed,
        public array $documents,
    ) {}

    public static function forCase(Injury $case, bool $closed): self
    {
        return new self(
            patientId: EncryptedId::encode((int) $case->patient?->id),
            patientName: $case->patient?->fullName() ?? '',
            caseId: EncryptedId::encode((int) $case->id),
            title: (string) ($case->title ?? ''),
            closed: $closed,
            documents: $case->documents->map(static fn (InjuryDocument $document): CaseDocumentData => CaseDocumentData::forDocument($document))->values()->all(),
        );
    }
}
