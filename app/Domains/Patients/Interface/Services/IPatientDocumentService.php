<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Models\PatientDocument;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

interface IPatientDocumentService
{
    public function listForPatient(int $patientUserId): Collection;

    public function countForPatient(int $patientUserId): int;

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function listForPatientAndTherapist(int $patientUserId, int $therapistUserId): Collection;

    public function findById(int $id): ?PatientDocument;

    public function upload(UploadPatientDocumentData $data): PatientDocument;

    public function delete(PatientDocument $document): void;

    public function temporaryDownloadUrl(PatientDocument $document, ?DateTimeInterface $expiresAt = null): string;
}
