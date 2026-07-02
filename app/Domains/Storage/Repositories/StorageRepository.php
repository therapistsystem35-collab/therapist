<?php

declare(strict_types=1);

namespace App\Domains\Storage\Repositories;

use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class StorageRepository implements IStorageRepository
{
    public function __construct(
        private readonly IFileUsageRepository $fileUsageRepository,
    ) {}

    public function getUsedBytes(int $therapistProfileId): int
    {
        $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

        return $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
    }

    public function getQuotaMb(int $therapistProfileId): int
    {
        $value = DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('max_storage');

        return (int) ($value ?? 5120);
    }

    public function getFileCount(int $therapistProfileId): int
    {
        $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

        $patientDocCount = (int) DB::table('patient_document')
            ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->count();

        $injuryDocCount = (int) DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->count();

        return $patientDocCount + $injuryDocCount;
    }

    public function calculateActualUsedBytes(int $therapistProfileId): int
    {
        $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

        $patientBytes = DB::table('patient_document')
            ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->whereNotNull('patient_document.file_size')
            ->sum('patient_document.file_size');

        $injuryBytes = DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->whereNotNull('injury_documents.file_size')
            ->sum('injury_documents.file_size');

        return (int) ($patientBytes + $injuryBytes);
    }

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void
    {
        DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->update(['max_storage' => $quotaMb]);
    }

    public function getSystemStats(): array
    {
        $row = DB::table('therapist_profiles')
            ->selectRaw("
                COALESCE(SUM(storage_used_bytes), 0)                          AS total_used_bytes,
                COUNT(CASE WHEN storage_used_bytes * 100.0 /
                    NULLIF(COALESCE(max_storage, 5120)::BIGINT * 1024 * 1024, 0) >= 95
                    THEN 1 END)                                               AS at_limit_count,
                COUNT(CASE WHEN storage_used_bytes * 100.0 /
                    NULLIF(COALESCE(max_storage, 5120)::BIGINT * 1024 * 1024, 0) >= 80
                    AND storage_used_bytes * 100.0 /
                    NULLIF(COALESCE(max_storage, 5120)::BIGINT * 1024 * 1024, 0) < 95
                    THEN 1 END)                                               AS near_limit_count,
                COUNT(*)                                                       AS total_therapists
            ")
            ->first();

        return [
            'total_used_bytes' => (int) $row->total_used_bytes,
            'at_limit_count' => (int) $row->at_limit_count,
            'near_limit_count' => (int) $row->near_limit_count,
            'total_therapists' => (int) $row->total_therapists,
        ];
    }

    public function listWithUsage(string $search, int $perPage): LengthAwarePaginator
    {
        return DB::table('therapist_profiles')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->select([
                'therapist_profiles.id',
                'therapist_profiles.storage_used_bytes',
                'therapist_profiles.max_storage',
                DB::raw("CONCAT(users.first_name, ' ', users.last_name) AS full_name"),
                'users.email',
                'users.phone',
                DB::raw("
                    ROUND(
                        therapist_profiles.storage_used_bytes * 100.0 /
                        NULLIF(COALESCE(therapist_profiles.max_storage, 5120)::BIGINT * 1024 * 1024, 0),
                        1
                    ) AS used_percent
                "),
            ])
            ->when(! blank($search), function ($query) use ($search): void {
                $term = '%'.mb_strtolower($search).'%';
                $query->where(function ($q) use ($term): void {
                    $q->whereRaw('LOWER(users.first_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$term])
                        ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$term])
                        ->orWhereRaw('LOWER(users.email) LIKE ?', [$term])
                        ->orWhereRaw('users.phone LIKE ?', [$term])
                        ->orWhereRaw('LOWER(CAST(therapist_profiles.id AS TEXT)) LIKE ?', [$term]);
                });
            })
            ->orderByRaw('used_percent DESC NULLS LAST')
            ->orderBy('therapist_profiles.id')
            ->paginate($perPage);
    }

    private function therapistUserIdForProfile(int $therapistProfileId): int
    {
        return (int) DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('user_id');
    }
}
