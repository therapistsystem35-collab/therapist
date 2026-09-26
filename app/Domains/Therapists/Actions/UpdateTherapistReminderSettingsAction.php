<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\UpdateTherapistReminderDisplayNameData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderSettingsData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

final class UpdateTherapistReminderSettingsAction
{
    public function __construct(
        private readonly UpdateTherapistReminderDisplayNameAction $nameAction,
        private readonly UpdateTherapistReminderTimingAction $timingAction,
    ) {}

    public function execute(UpdateTherapistReminderSettingsData $data): TherapistProfile
    {
        return DB::transaction(function () use ($data): TherapistProfile {
            $profile = $this->nameAction->execute(new UpdateTherapistReminderDisplayNameData(
                therapistUserId: $data->therapistUserId,
                reminderDisplayName: $data->reminderDisplayName,
            ));

            // No timing in the save: the timing action (and its re-arm) is not run.
            if ($data->reminderMode === null) {
                return $profile;
            }

            return $this->timingAction->execute(new UpdateTherapistReminderTimingData(
                therapistUserId: $data->therapistUserId,
                reminderMode: $data->reminderMode,
                reminderTime: $data->reminderTime,
            ));
        });
    }
}
