<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Therapists\Actions\RemoveTherapistPhotoAction;
use App\Domains\Therapists\Actions\UpdateTherapistPhotoAction;
use App\Domains\Therapists\Requests\TherapistPhotoRules;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Requests\UpdateOwnProfileRules;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Profile tab of the physio settings: name and contact details, and the profile photo.
 */
final class PhysioProfileSettingsController
{
    public function update(Request $request, UpdateAuthenticatedUserProfileAction $action, PhoneE164Normalizer $phones): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('updateProfile', $user);

        if ($request->has('phone')) {
            $request->merge([
                'phone' => $phones->format((string) $request->input('phone')) ?? (string) $request->input('phone'),
            ]);
        }

        $data = $request->validate(UpdateOwnProfileRules::rules((int) $user->id), UpdateOwnProfileRules::messages());
        $action->execute($user, UpdateAuthenticatedUserProfileDTO::fromArray($data));

        return MutationResultResource::of(['saved' => true]);
    }

    public function updatePhoto(Request $request, UpdateTherapistPhotoAction $action, TherapistPhotoService $photos): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $request->validate(TherapistPhotoRules::rules(), TherapistPhotoRules::messages());
        $action->execute($user, (string) file_get_contents((string) $request->file('photo')?->getRealPath()));

        return MutationResultResource::of(['photo_url' => $photos->urlFor((int) $user->id, 128)]);
    }

    public function destroyPhoto(RemoveTherapistPhotoAction $action): JsonResponse
    {
        $action->execute(PhysioRecords::therapist(requireActive: true));

        return MutationResultResource::of(['photo_url' => null]);
    }
}
