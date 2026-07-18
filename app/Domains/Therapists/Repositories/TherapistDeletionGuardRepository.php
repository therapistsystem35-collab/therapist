<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\Interface\Repositories\ITherapistDeletionGuardRepository;
use Illuminate\Support\Facades\DB;

class TherapistDeletionGuardRepository implements ITherapistDeletionGuardRepository
{
    public function getBlockingReasons(int $therapistUserId): array
    {
        $reasons = [];

        if (DB::table('patients')
            ->where('therapist_id', $therapistUserId)
            ->whereNull('deleted_at')
            ->exists()) {
            $reasons[] = 'This therapist has linked patient relationships.';
        }

        if (DB::table('patients')
            ->where('user_id', $therapistUserId)
            ->whereNull('deleted_at')
            ->exists()) {
            $reasons[] = 'This user has a patient profile linked.';
        }

        return $reasons;
    }
}
