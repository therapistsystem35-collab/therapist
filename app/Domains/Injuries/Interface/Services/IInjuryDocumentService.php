<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Services;

use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Database\Eloquent\Collection;

interface IInjuryDocumentService
{
    public function listForCase(int $injuryId): Collection;

    public function findById(int $id): ?InjuryDocument;

    public function upload(UploadInjuryDocumentData $data): InjuryDocument;

    public function delete(InjuryDocument $document): void;

    public function temporaryDownloadUrl(int $documentId): string;
}
