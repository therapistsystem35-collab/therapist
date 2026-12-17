<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Repositories\InjuryDocumentRepository;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Storage\Support\ContentDispositionFilename;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Database\Eloquent\Collection;

class InjuryDocumentService
{
    public function __construct(
        private readonly InjuryDocumentRepository $injuryDocumentRepository,
    ) {}

    public function listForCase(int $injuryId): Collection
    {
        return $this->injuryDocumentRepository->listForCase($injuryId);
    }

    /**
     * @param  list<int>  $injuryIds
     */
    public function listForInjuryIds(array $injuryIds): Collection
    {
        return $this->injuryDocumentRepository->listForInjuryIds($injuryIds);
    }

    public function findById(int $id): ?InjuryDocument
    {
        return $this->injuryDocumentRepository->findById($id);
    }

    public function upload(UploadInjuryDocumentData $data): InjuryDocument
    {
        $this->assertCaseOpenForInjury($data->injuryId);

        return $this->injuryDocumentRepository->create([
            'injury_id' => $data->injuryId,
            'uploaded_by' => $data->uploadedBy,
            'file_path' => $data->filePath,
            'file_name' => $data->fileName,
            'file_type' => $data->fileType,
            'file_size' => $data->fileSize,
            'formatted_file_size' => $data->formattedFileSize,
            'file_hash' => $data->fileHash,
            'category' => $data->category,
        ]);
    }

    public function delete(InjuryDocument $document): void
    {
        $this->assertCaseOpenForInjury((int) $document->injury_id);

        $this->injuryDocumentRepository->delete($document);
    }

    /**
     * A five-minute link to the stored file. `$inline` asks the browser to show it in the tab (with the
     * content type taken from the file extension, so the PDF viewer or image opens) instead of saving it.
     */
    public function temporaryDownloadUrl(int $documentId, bool $inline = false): string
    {
        $document = $this->injuryDocumentRepository->findById($documentId);

        if ($document === null) {
            throw new InjuryDocumentFileNotFoundException('Document not found.');
        }

        $path = PatientDocumentStorage::normalizePath((string) $document->file_path);

        if ($path === '' || ! PatientDocumentStorage::disk()->exists($path)) {
            throw new InjuryDocumentFileNotFoundException('File not found in storage.');
        }

        return PatientDocumentStorage::disk()->temporaryUrl(
            $path,
            now()->addMinutes(5),
            ContentDispositionFilename::responseOverrides((string) $document->file_name, $path, $inline),
        );
    }

    private function assertCaseOpenForInjury(int $injuryId): void
    {
        $case = Injury::query()->find($injuryId);

        if ($case === null) {
            throw new InjuryDocumentFileNotFoundException('Case not found.');
        }

        CaseMutationGuard::assertOpen($case, 'Cannot modify documents on a closed case.');
    }
}
