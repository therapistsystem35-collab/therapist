<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Repositories;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Collection;

class InjuryRepository
{
    /**
     * Columns for the patient profile cases list (and in-memory search).
     * Includes `cause` (shown under the title) but skips other encrypted
     * clinical blobs the list never renders.
     *
     * @var list<string>
     */
    private const CASE_LIST_COLUMNS = [
        'id',
        'user_id',
        'therapist_id',
        'title',
        'body_area',
        'severity',
        'cause',
        'injury_type',
        'injury_date',
        'end_date',
        'status',
        'report_generated_at',
        'created_at',
        'updated_at',
    ];

    public function createForPatient(CreateCaseData $data): Injury
    {
        return Injury::query()->create([
            'user_id' => $data->patientUserId,
            'therapist_id' => $data->therapistUserId,
            'title' => $data->title,
            'diagnose' => $data->diagnose,
            'injury_type' => $data->injuryType,
            'body_area' => $data->bodyArea,
            'severity' => $data->severity,
            'cause' => $data->cause,
            'injury_date' => $data->injuryDate,
            'status' => $data->status,
            'notes' => $data->notes,
        ]);
    }

    public function listForPatient(int $patientUserId, int $therapistUserId): Collection
    {
        return Injury::query()
            ->select(self::CASE_LIST_COLUMNS)
            ->with('formEntries.template')
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Id, title, and status for this therapist's cases. Used by the global files tree.
     */
    public function listCaseSummariesForPatient(int $patientUserId, int $therapistUserId): Collection
    {
        return Injury::query()
            ->select(['id', 'user_id', 'therapist_id', 'title', 'status'])
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->get();
    }

    public function findCaseSummaryForTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): ?Injury {
        return Injury::query()
            ->select(['id', 'user_id', 'therapist_id', 'title', 'status'])
            ->whereKey($injuryId)
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findForPatient(int $injuryId, int $patientUserId): ?Injury
    {
        return Injury::query()
            ->with([
                'workoutSessions.therapist',
                'documents.uploader',
                'lifestyles',
                'psychologicalRecords',
                'painPoints',
            ])
            ->whereKey($injuryId)
            ->where('user_id', $patientUserId)
            ->first();
    }

    /**
     * Case graph for the agent payload. Documents are never loaded.
     */
    public function findOwnedCaseForTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): ?Injury {
        return Injury::query()
            ->with([
                'lifestyles',
                'psychologicalRecords',
                'painPoints',
            ])
            ->whereKey($injuryId)
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findOwnedCaseRowForTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): ?Injury {
        return Injury::query()
            ->whereKey($injuryId)
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function caseBelongsToPatient(int $injuryId, int $patientUserId): bool
    {
        if ($injuryId <= 0 || $patientUserId <= 0) {
            return false;
        }

        return Injury::query()
            ->whereKey($injuryId)
            ->where('user_id', $patientUserId)
            ->exists();
    }

    public function caseBelongsToPatientAndTherapist(
        int $injuryId,
        int $patientUserId,
        int $therapistUserId,
    ): bool {
        if ($injuryId <= 0 || $patientUserId <= 0 || $therapistUserId <= 0) {
            return false;
        }

        return Injury::query()
            ->whereKey($injuryId)
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateCase(Injury $injury, array $attributes): Injury
    {
        $injury->update($this->withReportAvailabilityFlag($injury, $attributes));

        return $injury->fresh([
            'workoutSessions.therapist',
            'documents.uploader',
            'lifestyles',
            'psychologicalRecords',
            'painPoints',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateReferralBackground(Injury $injury, array $attributes): Injury
    {
        $injury->update($attributes);

        return $injury->fresh([
            'workoutSessions.therapist',
            'documents.uploader',
            'lifestyles',
            'psychologicalRecords',
            'painPoints',
        ]);
    }

    public function closeCase(Injury $injury): Injury
    {
        $injury->update($this->withReportAvailabilityFlag($injury, [
            'status' => 'closed',
            'end_date' => now(),
        ]));

        return $injury->fresh([
            'workoutSessions.therapist',
            'documents.uploader',
            'lifestyles',
            'psychologicalRecords',
            'painPoints',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withReportAvailabilityFlag(Injury $injury, array $attributes): array
    {
        $newStatus = $attributes['status'] ?? $injury->status;

        if ($newStatus === 'closed' && $injury->report_generated_at === null) {
            $attributes['report_generated_at'] = now();
        }

        return $attributes;
    }
}
