<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Requests\TherapistTimezoneRules;
use App\Domains\Therapists\Support\LbpRate;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Practice tab of the physio settings: the LBP rate and the practice time zone. Locations have
 * their own controller (PhysioLocationSettingsController).
 */
final class PhysioPracticeSettingsController
{
    /** The rate may be typed with separators ("89,500"); anything but a whole number ≥ 1 is a 422 on `lbp_rate`. */
    public function updateCurrency(Request $request, UpdateTherapistCurrencyAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $this->profile($user);
        $rate = LbpRate::parse((string) $request->input('lbp_rate', ''));

        if (! LbpRate::isValid($rate)) {
            throw ValidationException::withMessages(['lbp_rate' => 'Enter a whole number of 1 or more.']);
        }

        $action->execute(new UpdateTherapistCurrencyData(
            therapistUserId: (int) $user->id,
            currency: (string) $profile->currency,
            lbpRate: $rate,
        ));

        return MutationResultResource::of(['lbp_rate' => LbpRate::format($rate)]);
    }

    /** `reminders_rearmed`: how many sent reminders the new zone puts back in the queue. */
    public function updateTimezone(Request $request, UpdateTherapistTimezoneAction $action, RearmTherapistUpcomingRemindersAction $rearm): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $this->profile($user);
        $timezone = (string) $request->validate(TherapistTimezoneRules::rules())['timezone'];
        $completed = $rearm->countCompletedByTimezoneChange((int) $user->id, $timezone);

        $action->execute(new UpdateTherapistTimezoneData(therapistUserId: (int) $user->id, timezone: $timezone));

        return MutationResultResource::of(['timezone' => $timezone, 'reminders_rearmed' => $completed]);
    }

    private function profile(User $user): TherapistProfile
    {
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        return $profile;
    }
}
