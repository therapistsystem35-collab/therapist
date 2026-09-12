<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Repositories;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Collection;

class InjuryRepository implements IInjuryRepository
{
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
            ->with('formEntries.template')
            ->where('user_id', $patientUserId)
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->get();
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
