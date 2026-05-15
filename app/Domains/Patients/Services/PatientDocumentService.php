<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Interface\Repositories\IPatientDocumentRepository;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\PatientDocument;
use Illuminate\Database\Eloquent\Collection;

class PatientDocumentService implements IPatientDocumentService
{
    public function __construct(
        private readonly IPatientDocumentRepository $patientDocumentRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->patientDocumentRepository->listForPatient($patientUserId);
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
            'file_url' => $data->fileUrl,
            'file_name' => $data->fileName,
            'file_type' => $data->fileType,
            'category' => $data->category,
        ]);
    }

    public function delete(PatientDocument $document): void
    {
        $this->patientDocumentRepository->delete($document);
    }
}
