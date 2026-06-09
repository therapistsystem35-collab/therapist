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
        return (int) DB::table('patient_document')
            ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistProfileId)
            ->count();
    }

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void
    {
        DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->update(['storage_quota_mb' => $quotaMb]);
    }
}
