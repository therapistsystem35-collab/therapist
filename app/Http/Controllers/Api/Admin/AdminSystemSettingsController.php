<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Backup\Actions\GenerateManualDatabaseBackupAction;
use App\Core\Backup\Exceptions\BackupFailedException;
use App\Core\Logging\LogRedactor;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Requests\UpdateNotificationSettingsRules;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Actions\UpdateAdminProfileAction;
use App\Domains\Users\DTO\UpdateAdminProfileDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PasswordChangeGuard;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Http\Resources\AdminNotificationSettingsResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Admin system settings.
 *
 * Only `expiry_reminders` has a sender (`SubscriptionExpiryService`); the page keeps the other notification toggles disabled.
 * The database backup streams the existing encrypted dump.
 */
final class AdminSystemSettingsController
{
    public function show(AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        return response()->json([
            'data' => $this->payload($row, $this->admin()),
        ]);
    }

    public function updateGeneral(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate([
            'formGeneral.maintenance_mode' => ['boolean'],
            'formGeneral.plans_purchase_enabled' => ['boolean'],
            'formGeneral.waiting_list_enabled' => ['boolean'],
            'formGeneral.whatsapp_reminders_enabled' => ['boolean'],
        ], [], [
            'formGeneral.maintenance_mode' => 'maintenance mode',
            'formGeneral.plans_purchase_enabled' => 'plans purchasing',
            'formGeneral.waiting_list_enabled' => 'waiting list homepage visibility',
            'formGeneral.whatsapp_reminders_enabled' => 'whatsapp reminders and activation messages',
        ]);

        try {
            $saved = $settings->updateGeneral(UpdateGeneralSettingsDTO::fromArray($validated['formGeneral'] ?? []));
        } catch (Throwable $e) {
            return $this->saveFailed($e);
        }

        return response()->json([
            'title' => 'General settings saved successfully',
            'data' => [
                'formGeneral' => $this->general($saved),
            ],
        ]);
    }

    public function updateNotifications(Request $request, AdminSettingService $settings): AdminNotificationSettingsResource|JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(UpdateNotificationSettingsRules::rules(), [], UpdateNotificationSettingsRules::attributes());

        try {
            $saved = $settings->updateNotifications(UpdateNotificationSettingsDTO::fromArray($validated['formNotifications']));
        } catch (Throwable $e) {
            return $this->saveFailed($e);
        }

        return (new AdminNotificationSettingsResource($saved))
            ->additional(['title' => 'Notification settings saved successfully']);
    }

    public function updateProfile(Request $request, UpdateAdminProfileAction $action): JsonResponse
    {
        $user = $this->admin();
        Gate::authorize('update', $user);

        $validated = $request->validate([
            'formProfile.email' => ['required', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule($user->id)],
            'formProfile.phone' => ['required', 'string', 'max:20', UserCredentialGuard::uniquePhoneRule($user->id)],
        ], [], [
            'formProfile.email' => 'email',
            'formProfile.phone' => 'phone number',
        ]);

        try {
            $action->execute($user, UpdateAdminProfileDTO::fromArray($validated['formProfile']));
        } catch (Throwable $e) {
            return $this->saveFailed($e);
        }

        $user->refresh();

        return response()->json([
            'title' => 'Profile saved successfully',
            'data' => [
                'formProfile' => [
                    'email' => (string) $user->email,
                    'phone' => (string) ($user->phone ?? ''),
                ],
            ],
        ]);
    }

    public function updateActivationLimits(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate([
            'formActivationLimits.activation_sends_per_therapist_per_hour' => ['required', 'integer', 'min:1'],
            'formActivationLimits.activation_sends_per_patient_per_15min' => ['required', 'integer', 'min:1'],
        ], [], [
            'formActivationLimits.activation_sends_per_therapist_per_hour' => 'activation sends per therapist per hour',
            'formActivationLimits.activation_sends_per_patient_per_15min' => 'activation sends per patient per 15 minutes',
        ]);

        try {
            $saved = $settings->updateActivationLimits(UpdateActivationLimitSettingsDTO::fromArray($validated['formActivationLimits']));
        } catch (Throwable $e) {
            return $this->saveFailed($e);
        }

        return response()->json([
            'title' => 'Activation limits saved successfully',
            'data' => [
                'formActivationLimits' => [
                    'activation_sends_per_therapist_per_hour' => (int) $saved->activation_sends_per_therapist_per_hour,
                    'activation_sends_per_patient_per_15min' => (int) $saved->activation_sends_per_patient_per_15min,
                ],
            ],
        ]);
    }

    public function updatePassword(Request $request, UserService $users): JsonResponse
    {
        $user = $this->admin();
        Gate::authorize('updatePassword', $user);

        try {
            PasswordChangeGuard::check($user->id);
        } catch (PasswordChangeRateLimitException $e) {
            return response()->json([
                'title' => 'Too many password change attempts',
                'body' => $e->getMessage(),
            ], 429);
        }

        $validated = $request->validate([
            'formPassword.password' => ['required', 'string', Password::default()],
            'formPassword.confirm_password' => ['required', 'string', 'same:formPassword.password'],
        ], [], [
            'formPassword.password' => 'password',
            'formPassword.confirm_password' => 'password confirmation',
        ]);

        try {
            $users->updatePassword($user, UpdateAuthenticatedUserPasswordDTO::fromArray($validated['formPassword']));
        } catch (Throwable $e) {
            return $this->saveFailed($e);
        }

        return response()->json([
            'title' => 'Password changed successfully',
            'body' => 'Use your new password the next time you sign in.',
        ]);
    }

    public function downloadDatabaseBackup(GenerateManualDatabaseBackupAction $action): StreamedResponse|JsonResponse
    {
        Gate::authorize('downloadDatabaseBackup');

        try {
            return $action->execute((int) Auth::id());
        } catch (BackupFailedException $e) {
            Log::error('Admin manual database backup failed', [
                'error' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
            ]);

            return response()->json([
                'title' => 'Database backup failed',
                'body' => 'Could not generate the encrypted backup. Check server logs and try again.',
            ], 500);
        } catch (Throwable $e) {
            report($e);
            Log::error('Admin manual database backup failed', [
                'error' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
            ]);

            return response()->json([
                'title' => 'Database backup failed',
                'body' => 'Something went wrong while generating the backup. Please try again.',
            ], 500);
        }
    }

    private function admin(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AdminSetting $row, User $user): array
    {
        return [
            'formGeneral' => $this->general($row),
            'formNotifications' => (new AdminNotificationSettingsResource($row))->resolve(),
            'formActivationLimits' => [
                'activation_sends_per_therapist_per_hour' => (int) $row->activation_sends_per_therapist_per_hour,
                'activation_sends_per_patient_per_15min' => (int) $row->activation_sends_per_patient_per_15min,
            ],
            'formProfile' => [
                'email' => (string) $user->email,
                'phone' => (string) ($user->phone ?? ''),
            ],
            'phone_countries' => PhoneCountryHelper::options(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function general(AdminSetting $row): array
    {
        return [
            'maintenance_mode' => (bool) $row->maintenance_mode,
            'plans_purchase_enabled' => (bool) $row->plans_purchase_enabled,
            'waiting_list_enabled' => (bool) $row->waiting_list_enabled,
            'whatsapp_reminders_enabled' => (bool) $row->whatsapp_reminders_enabled,
        ];
    }

    private function saveFailed(Throwable $e): JsonResponse
    {
        Log::error('Admin settings save failed', ['exception' => $e]);

        return response()->json([
            'title' => 'Save failed',
            'body' => 'Something went wrong while saving. Please try again.',
        ], 500);
    }
}
