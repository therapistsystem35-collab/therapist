<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\PatientDocument;
use Illuminate\Database\Eloquent\Collection;

interface IPatientDocumentRepository
{
    public function listForPatient(int $patientUserId): Collection;

    public function findById(int $id): ?PatientDocument;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PatientDocument;

    public function delete(PatientDocument $document): void;
}
