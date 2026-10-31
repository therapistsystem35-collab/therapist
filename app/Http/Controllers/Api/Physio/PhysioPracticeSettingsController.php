<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Requests\Api\UpdatePhysioCurrencyRequest;
use App\Http\Requests\Api\UpdatePhysioReminderTimingRequest;
use App\Http\Requests\Api\UpdatePhysioTimezoneRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Practice prefs: timezone, currency, reminder timing.
 */
final class PhysioPracticeSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;

        abort_if($profile === null, 404, 'Therapist profile not found.');
        Gate::authorize('update', $profile);

        return response()->json([
            'data' => $this->practicePayload($profile),
            'meta' => [
                'timezone_options' => collect(TherapistTimezone::identifiers())
                    ->map(static fn (string $id): array => [
                        'value' => $id,
                        'label' => TherapistTimezone::label($id).' ('.$id.')',
                    ])
                    ->values()
                    ->all(),
                'currency_options' => [
                    ['value' => 'USD', 'label' => 'USD'],
                    ['value' => 'LBP', 'label' => 'LBP'],
                ],
                'reminder_mode_options' => collect(ReminderMode::cases())
                    ->map(static fn (ReminderMode $mode): array => [
                        'value' => $mode->value,
                        'label' => $mode->label(),
                    ])
                    ->values()
                    ->all(),
            ],
        ]);
    }

    public function updateTimezone(
        UpdatePhysioTimezoneRequest $request,
        UpdateTherapistTimezoneAction $action,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;

        abort_if($profile === null, 404, 'Therapist profile not found.');
        Gate::authorize('update', $profile);

        $updated = $action->execute(new UpdateTherapistTimezoneData(
            therapistUserId: (int) $user->id,
            timezone: (string) $request->validated('timezone'),
        ));

        return response()->json([
            'data' => $this->practicePayload($updated),
        ]);
    }

    public function updateCurrency(
        UpdatePhysioCurrencyRequest $request,
        UpdateTherapistCurrencyAction $action,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;

        abort_if($profile === null, 404, 'Therapist profile not found.');
        Gate::authorize('update', $profile);

        $validated = $request->validated();
        $updated = $action->execute(new UpdateTherapistCurrencyData(
            therapistUserId: (int) $user->id,
            currency: (string) $validated['currency'],
            lbpRate: (float) $validated['lbp_rate'],
        ));

        return response()->json([
            'data' => $this->practicePayload($updated),
        ]);
    }

    public function updateReminders(
        UpdatePhysioReminderTimingRequest $request,
        UpdateTherapistReminderTimingAction $action,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;

        abort_if($profile === null, 404, 'Therapist profile not found.');
        Gate::authorize('update', $profile);

        $validated = $request->validated();
        $mode = ReminderMode::from((string) $validated['reminder_mode']);
        $updated = $action->execute(new UpdateTherapistReminderTimingData(
            therapistUserId: (int) $user->id,
            reminderMode: $mode,
            reminderTime: isset($validated['reminder_time']) ? (string) $validated['reminder_time'] : null,
        ));

        return response()->json([
            'data' => $this->practicePayload($updated),
        ]);
    }

    /**
     * @return array{
     *     timezone: string,
     *     currency: string,
     *     lbp_rate: float,
     *     reminder_mode: string,
     *     reminder_time: string|null
     * }
     */
    private function practicePayload(TherapistProfile $profile): array
    {
        $mode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;
        $time = is_string($profile->reminder_time) ? substr($profile->reminder_time, 0, 5) : null;

        return [
            'timezone' => TherapistTimezone::current($profile),
            'currency' => (string) ($profile->currency ?? 'USD'),
            'lbp_rate' => (float) ($profile->lbp_rate ?? 1),
            'reminder_mode' => $mode->value,
            'reminder_time' => $time,
        ];
    }
}
