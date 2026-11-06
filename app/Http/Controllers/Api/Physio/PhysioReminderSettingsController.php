<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Actions\UpdateTherapistReminderSettingsAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderSettingsData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Requests\TherapistReminderSettingsRules;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Reminders tab of the physio settings: when WhatsApp reminders go out and the name on them.
 * Only with the automation feature of the plan (403 without).
 */
final class PhysioReminderSettingsController
{
    public function update(Request $request, UpdateTherapistReminderSettingsAction $action, FeatureAccessService $features): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        abort_unless($features->hasAutomation((int) $user->id), 403);
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $data = $request->validate(TherapistReminderSettingsRules::settingsRules());
        $mode = ReminderMode::from((string) $data['formReminderMode']);

        $action->execute(new UpdateTherapistReminderSettingsData(
            therapistUserId: (int) $user->id,
            reminderDisplayName: (string) ($data['formReminderDisplayName'] ?? ''),
            reminderMode: $mode,
            reminderTime: $mode === ReminderMode::FixedTime ? (string) ($data['formReminderTime'] ?? '') : null,
        ));

        return MutationResultResource::of(['saved' => true]);
    }
}
