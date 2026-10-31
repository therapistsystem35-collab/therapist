<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Domains\Therapists\Services\TherapistService;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class AdminTherapistDetailController extends Controller
{
    public function show(string $therapist, TherapistAdminDetailService $detail): JsonResponse
    {
        $profileId = SpaEncryptedId::decodeOrAbort($therapist);
        $profile = TherapistProfile::query()->findOrFail($profileId);
        Gate::authorize('view', $profile);

        $data = $detail->execute($profileId);
        abort_if($data === null, 404);

        return response()->json(['data' => $this->serialize($data)]);
    }

    public function update(
        string $therapist,
        Request $request,
        TherapistService $therapistService,
    ): JsonResponse {
        $profileId = SpaEncryptedId::decodeOrAbort($therapist);
        $profile = TherapistProfile::query()->findOrFail($profileId);
        Gate::authorize('update', $profile);

        $validated = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['sometimes', 'string', 'max:80'],
            'email' => ['sometimes', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date'],
            'license_nb' => ['nullable', 'string', 'max:80'],
            'clinic_address' => ['nullable', 'string', 'max:500'],
            'type' => ['nullable', 'string'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $updated = $therapistService->updateTherapist(
            $profileId,
            UpdateTherapistDTO::fromArray($validated),
        );

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $updated->id),
            ],
        ]);
    }

    public function toggleStatus(
        string $therapist,
        Request $request,
        TherapistService $therapistService,
    ): JsonResponse {
        $profileId = SpaEncryptedId::decodeOrAbort($therapist);
        $profile = TherapistProfile::query()->findOrFail($profileId);
        Gate::authorize('update', $profile);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $therapistService->toggleTherapistStatus($profileId, (bool) $validated['is_active']);

        return response()->json(['ok' => true]);
    }

    public function destroy(string $therapist, TherapistService $therapistService): JsonResponse
    {
        $profileId = SpaEncryptedId::decodeOrAbort($therapist);
        $profile = TherapistProfile::query()->findOrFail($profileId);
        Gate::authorize('delete', $profile);

        $therapistService->deleteTherapist($profileId);

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(TherapistAdminDetailData $data): array
    {
        return [
            'id' => EncryptedId::encode($data->therapistProfileId),
            'user_id' => EncryptedId::encode($data->therapistUserId),
            'name' => $data->therapistName,
            'email' => $data->therapistEmail,
            'initials' => $data->therapistAvatarInitials,
            'is_active' => $data->isActive,
            'account_status' => $data->accountStatus,
            'subscription_plan' => $data->subscriptionPlan,
            'subscription_status' => $data->subscriptionStatus,
            'payment_status' => $data->paymentStatus,
            'total_patients' => $data->totalPatients,
            'max_patients' => $data->maxPatients,
            'phone' => $data->phone,
            'license_nb' => $data->licenseNb,
            'clinic_address' => $data->clinicAddress,
            'date_of_birth' => $data->dateOfBirth,
            'specialty' => $data->specialty,
            'reminder_mode' => $data->reminderMode,
            'reminder_mode_label' => $data->reminderModeLabel,
            'reminder_time_label' => $data->reminderTimeLabel,
            'subscription_ends_at' => $data->subscriptionEndsAt,
            'subscription_ends_at_human' => $data->subscriptionEndsAtHuman,
            'subscription_days_remaining' => $data->subscriptionDaysRemaining,
            'edit' => $data->editData,
            'can_resend_activation' => $data->canResendActivationLink,
            'has_known_password' => $data->therapistHasKnownPassword,
        ];
    }
}
