<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\Interface\Repositories\ITherapistDeletionGuardRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

class TherapistDeletionGuardRepository implements ITherapistDeletionGuardRepository
{
    public function getBlockingReasons(int $therapistUserId): array
    {
        $reasons = [];

        $therapistProfileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        if ($therapistProfileId !== 0
            && DB::table('patients')->where('therapist_id', $therapistProfileId)->exists()) {
            $reasons[] = 'This therapist has linked patient relationships.';
        }

        if ($this->exists('appointment_schedules', 'therapist_id', $therapistUserId)) {
            $reasons[] = 'This therapist has appointment records.';
        }

        if ($this->exists('injuries', 'therapist_id', $therapistUserId)) {
            $reasons[] = 'This therapist has injury / case records.';
        }

        if ($this->exists('workout_sessions', 'therapist_id', $therapistUserId)) {
            $reasons[] = 'This therapist has workout session records.';
        }

        if ($this->exists('templates', 'therapist_id', $therapistUserId)) {
            $reasons[] = 'This therapist has assessment templates.';
        }

        if ($this->exists('form_entries', 'therapist_id', $therapistUserId)) {
            $reasons[] = 'This therapist has form entries.';
        }

        if (DB::table('exercise')->where('user_id', $therapistUserId)->exists()) {
            $reasons[] = 'This therapist has exercises in the library.';
        }

        if ($this->hasNotificationRecords($therapistUserId)) {
            $reasons[] = 'This therapist has notifications.';
        }

        if ($this->exists('reminders', 'user_id', $therapistUserId)) {
            $reasons[] = 'This therapist has reminders.';
        }

        if ($this->exists('device_fingerprints', 'user_id', $therapistUserId)) {
            $reasons[] = 'This therapist has registered devices.';
        }

        if ($this->hasPaymentRecords($therapistUserId)) {
            $reasons[] = 'This therapist has payment / transaction history.';
        }

        if ($this->exists('patients', 'user_id', $therapistUserId)) {
            $reasons[] = 'This user has a patient profile linked.';
        }

        return $reasons;
    }

    private function exists(string $table, string $column, int $therapistUserId): bool
    {
        return DB::table($table)->where($column, $therapistUserId)->exists();
    }

    private function hasNotificationRecords(int $therapistUserId): bool
    {
        return DB::table('notifications')
            ->where(function ($query) use ($therapistUserId): void {
                $query->where('from_user_id', $therapistUserId)
                    ->orWhere('to_user_id', $therapistUserId);
            })
            ->exists();
    }

    private function hasPaymentRecords(int $therapistUserId): bool
    {
        return DB::table('payments')
            ->whereIn('subscription_id', function ($query) use ($therapistUserId): void {
                $query->select('id')
                    ->from('subscriptions')
                    ->where('therapist_id', $therapistUserId);
            })
            ->exists();
    }
}
