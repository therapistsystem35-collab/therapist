<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Interface\Repositories\IInjuryDocumentRepository;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Database\Eloquent\Collection;

class InjuryDocumentService implements IInjuryDocumentService
{
    public function __construct(
        private readonly IInjuryDocumentRepository $injuryDocumentRepository,
    ) {}

    public function listForCase(int $injuryId): Collection
    {
        return $this->injuryDocumentRepository->listForCase($injuryId);
    }

    public function findById(int $id): ?InjuryDocument
    {
        return $this->injuryDocumentRepository->findById($id);
    }

    public function upload(UploadInjuryDocumentData $data): InjuryDocument
    {
        return $this->injuryDocumentRepository->create([
            'injury_id' => $data->injuryId,
            'uploaded_by' => $data->uploadedBy,
            'file_url' => $data->fileUrl,
            'file_name' => $data->fileName,
            'file_type' => $data->fileType,
            'category' => $data->category,
        ]);
    }

    public function delete(InjuryDocument $document): void
    {
        $this->injuryDocumentRepository->delete($document);
    }
}
