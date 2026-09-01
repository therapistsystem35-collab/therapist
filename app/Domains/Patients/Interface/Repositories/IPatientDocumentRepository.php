<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\PatientDocument;
use Illuminate\Database\Eloquent\Collection;

interface IPatientDocumentRepository
{
    public function listForPatient(int $patientUserId): Collection;

    public function countForPatient(int $patientUserId): int;

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection;

    /**
     * Scoped to the given therapist via `patients.therapist_id` — a patient can be
     * linked to more than one therapist, and documents are not directly tagged with
     * a therapist_id, so this must join through `patients` rather than filtering
     * `patient_document.user_id` alone (which would leak another therapist's
     * uploads for a shared patient).
     */
    public function listForPatientAndTherapist(int $patientUserId, int $therapistUserId): Collection;

    public function findById(int $id): ?PatientDocument;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PatientDocument;

    public function delete(PatientDocument $document): void;
}
