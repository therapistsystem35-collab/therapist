<?php

declare(strict_types=1);

namespace App\Domains\Storage\Repositories;

use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use Illuminate\Support\Facades\DB;

final class StorageRepository implements IStorageRepository
{
    public function getUsedBytes(int $therapistProfileId): int
    {
        $value = DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('storage_used_bytes');

        return (int) ($value ?? 0);
    }

    public function getQuotaMb(int $therapistProfileId): int
    {
        $value = DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('storage_quota_mb');

        return (int) ($value ?? 5120);
    }

    public function getFileCount(int $therapistProfileId): int
    {
        $patientDocCount = (int) DB::table('patient_document')
            ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistProfileId)
            ->count();

        $injuryDocCount = (int) DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistProfileId)
            ->count();

        return $patientDocCount + $injuryDocCount;
    }

    public function calculateActualUsedBytes(int $therapistProfileId): int
    {
        $patientBytes = DB::table('patient_document')
            ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistProfileId)
            ->whereNotNull('patient_document.file_size')
            ->sum('patient_document.file_size');

        $injuryBytes = DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistProfileId)
            ->whereNotNull('injury_documents.file_size')
            ->sum('injury_documents.file_size');

        return (int) ($patientBytes + $injuryBytes);
    }

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void
    {
        DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->update(['storage_quota_mb' => $quotaMb]);
    }
}
