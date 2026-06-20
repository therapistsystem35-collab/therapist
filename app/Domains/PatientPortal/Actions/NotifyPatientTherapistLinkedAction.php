<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Notifications\Models\Notification;
use App\Domains\Therapists\Models\TherapistProfile;

class NotifyPatientTherapistLinkedAction
{
    public function execute(int $patientUserId, int $therapistProfileId): void
    {
        $therapistProfile = TherapistProfile::query()
            ->with('user')
            ->find($therapistProfileId);

        $therapistUser = $therapistProfile?->user;

        if ($therapistUser === null) {
            return;
        }

        $therapistName = trim(implode(' ', array_filter([
            $therapistUser->first_name !== null ? (string) $therapistUser->first_name : null,
            $therapistUser->last_name !== null ? (string) $therapistUser->last_name : null,
        ])));

        if ($therapistName === '') {
            $therapistName = 'Your therapist';
        }

        Notification::query()->create([
            'from_user_id' => (int) $therapistUser->id,
            'to_user_id' => $patientUserId,
            'title' => 'New therapist on your care team',
            'message' => "Dr. {$therapistName} has been added to your care team.",
            'type' => 'therapist_linked',
            'status' => 'unread',
        ]);
    }
}
