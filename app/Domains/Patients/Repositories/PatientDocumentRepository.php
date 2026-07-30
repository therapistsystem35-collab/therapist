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
            ->orderByDesc('created_at')
            ->get();
    }

    public function listForPatientAndTherapist(int $patientUserId, int $therapistUserId): Collection
    {
        // `patient_document` has no FK to a specific `patients` row, so a join
        // through `patients.therapist_id` only proves "this therapist has *some*
        // relationship with this patient" — it does not exclude another
        // therapist's uploads for the same shared patient. `uploaded_by` is the
        // only column that actually identifies whose relationship a given
        // document belongs to, so it must be the scoping filter here.
        return PatientDocument::query()
            ->where('user_id', $patientUserId)
            ->where('uploaded_by', $therapistUserId)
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
