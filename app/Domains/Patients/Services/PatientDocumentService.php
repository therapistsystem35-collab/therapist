<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Repositories\PatientDocumentRepository;
use App\Domains\Storage\Support\ContentDispositionFilename;
use App\Domains\Storage\Support\PatientDocumentStorage;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

class PatientDocumentService
{
    public function __construct(
        private readonly PatientDocumentRepository $patientDocumentRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->patientDocumentRepository->listForPatient($patientUserId);
    }

    public function countForPatient(int $patientUserId): int
    {
        return $this->patientDocumentRepository->countForPatient($patientUserId);
    }

    /**
     * @param  list<int>  $userIds
     */
    public function countForUserIds(array $userIds): int
    {
        return $this->patientDocumentRepository->countForUserIds($userIds);
    }

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->patientDocumentRepository->paginateForPatient($patientUserId, $page, $perPage);
    }

    /**
     * @return Collection<int, PatientDocument>
     */
    public function listForPatientAndTherapist(int $patientUserId, int $therapistUserId): Collection
    {
        return $this->patientDocumentRepository->listForPatientAndTherapist($patientUserId, $therapistUserId);
    }

    public function findById(int $id): ?PatientDocument
    {
        return $this->patientDocumentRepository->findById($id);
    }

    public function upload(UploadPatientDocumentData $data): PatientDocument
    {
        return $this->patientDocumentRepository->create([
            'user_id' => $data->patientUserId,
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

    public function delete(PatientDocument $document): void
    {
        $this->patientDocumentRepository->delete($document);
    }

    /**
     * A short-lived link to the stored file (five minutes unless `$expiresAt`). `$inline` asks the browser to show
     * it in the tab (PDF viewer or image, by file extension) instead of saving it; other types stay a download.
     */
    public function temporaryDownloadUrl(PatientDocument $document, ?DateTimeInterface $expiresAt = null, bool $inline = false): string
    {
        $path = PatientDocumentStorage::normalizePath($document->file_path);

        if ($path === '' || ! PatientDocumentStorage::disk()->exists($path)) {
            throw new PatientDocumentFileNotFoundException;
        }

        $expiresAt ??= now()->addMinutes(5);

        return PatientDocumentStorage::disk()->temporaryUrl(
            $path,
            $expiresAt,
            ContentDispositionFilename::responseOverrides((string) $document->file_name, $path, $inline),
        );
    }
}
