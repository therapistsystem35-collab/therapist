<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Requests\Api\UpdatePhysioCurrencyRequest;
use App\Http\Requests\Api\UpdatePhysioTimezoneRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React Batch D practice prefs: timezone + currency/LBP rate.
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

    /**
     * @return array{timezone: string, currency: string, lbp_rate: float}
     */
    private function practicePayload(TherapistProfile $profile): array
    {
        return [
            'timezone' => TherapistTimezone::current($profile),
            'currency' => (string) ($profile->currency ?? 'USD'),
            'lbp_rate' => (float) ($profile->lbp_rate ?? 1),
        ];
    }
}
