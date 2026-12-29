<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Requests\ChangeOwnPasswordRules;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PasswordChangeGuard;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Settings\SettingsDeviceData;
use App\Http\Data\Physio\Settings\SettingsDevicesData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Security tab of the physio settings: the password change (rate limited, a 422 on
 * `current_password` when blocked) and signing out another device (a 422 on `device` when it can't be).
 */
final class PhysioSecuritySettingsController
{
    public function updatePassword(Request $request, UserService $users): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('updatePassword', $user);

        try {
            PasswordChangeGuard::check((int) $user->id);
        } catch (PasswordChangeRateLimitException $e) {
            throw ValidationException::withMessages(['current_password' => $e->getMessage()]);
        }

        $data = $request->validate(ChangeOwnPasswordRules::rules(), [], ChangeOwnPasswordRules::attributes());

        $users->updatePassword($user, new UpdateAuthenticatedUserPasswordDTO(
            password: (string) $data['password'],
            passwordConfirmation: (string) $data['password_confirmation'],
        ));

        return MutationResultResource::of(['saved' => true]);
    }

    public function revokeDevice(Request $request, string $device, RevokeDeviceSessionAction $action, DeviceSessionService $devices): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $sessionId = $request->hasSession() ? (string) $request->session()->getId() : '';

        try {
            $action->execute($user, EncryptedId::decode($device), $sessionId);
        } catch (DeviceSessionNotRevocableException $e) {
            throw ValidationException::withMessages(['device' => $e->getMessage()]);
        }

        return new JsonResponse(['data' => new SettingsDevicesData(array_map(SettingsDeviceData::forDevice(...), $devices->listForUser((int) $user->id, $sessionId)))]);
    }
}
