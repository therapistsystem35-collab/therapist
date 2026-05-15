<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IPatientDocumentRepository;
use App\Domains\Patients\Models\PatientDocument;
use Illuminate\Database\Eloquent\Collection;

class PatientDocumentRepository implements IPatientDocumentRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return PatientDocument::query()
            ->where('user_id', $patientUserId)
            ->with('uploader')
            ->orderByDesc('created_at')
            ->get();
    }

    public function findById(int $id): ?PatientDocument
    {
        return PatientDocument::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PatientDocument
    {
        return PatientDocument::query()->create($attributes);
    }

    public function delete(PatientDocument $document): void
    {
        $document->delete();
    }
}
