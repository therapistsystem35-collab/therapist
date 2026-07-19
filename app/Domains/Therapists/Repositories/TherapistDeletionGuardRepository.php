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
            ->exists()) {
            $reasons[] = 'This therapist has patient relationship records.';
        }

        if (DB::table('patients')
            ->where('user_id', $therapistUserId)
            ->exists()) {
            $reasons[] = 'This user has a patient profile linked.';
        }

        if (DB::table('injuries')
            ->where('therapist_id', $therapistUserId)
            ->exists()) {
            $reasons[] = 'This therapist has clinical injury records.';
        }

        if (DB::table('appointment_schedules')
            ->where('therapist_id', $therapistUserId)
            ->exists()) {
            $reasons[] = 'This therapist has appointment records.';
        }

        if (DB::table('transactions')
            ->where('therapist_id', $therapistUserId)
            ->exists()) {
            $reasons[] = 'This therapist has finance transaction records.';
        }

        return $reasons;
    }
}
