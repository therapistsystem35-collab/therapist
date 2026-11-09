<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Backup\Actions\GenerateManualDatabaseBackupAction;
use App\Core\Backup\Exceptions\BackupFailedException;
use App\Core\Logging\LogRedactor;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Requests\AdminSystemSettingsRules;
use App\Domains\Settings\Requests\UpdateNotificationSettingsRules;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Actions\UpdateAdminProfileAction;
use App\Domains\Users\DTO\UpdateAdminProfileDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Requests\AdminAccountRules;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PasswordChangeGuard;
use App\Http\Resources\Admin\Settings\AdminSystemSettingsResource;
use App\Http\Resources\AdminNotificationSettingsResource;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Admin system settings.
 *
 * Only `expiry_reminders` has a sender (`SubscriptionExpiryService`); the page keeps the other notification toggles disabled.
 * Each save answers the stored values of its form. The database backup streams the existing encrypted dump.
 */
final class AdminSystemSettingsController
{
    public function show(AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        return (new AdminSystemSettingsResource($row, $this->admin()))->response();
    }

    public function updateGeneral(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(AdminSystemSettingsRules::general(), [], AdminSystemSettingsRules::generalAttributes());
        $saved = $settings->updateGeneral(UpdateGeneralSettingsDTO::fromArray($validated['formGeneral'] ?? []));

        return MutationResultResource::of(AdminSystemSettingsResource::general($saved));
    }

    public function updateNotifications(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(UpdateNotificationSettingsRules::rules(), [], UpdateNotificationSettingsRules::attributes());
        $saved = $settings->updateNotifications(UpdateNotificationSettingsDTO::fromArray($validated['formNotifications']));

        return MutationResultResource::of((new AdminNotificationSettingsResource($saved))->resolve($request));
    }

    public function updateProfile(Request $request, UpdateAdminProfileAction $action): JsonResponse
    {
        $user = $this->admin();
        Gate::authorize('update', $user);

        $validated = $request->validate(AdminAccountRules::profile((int) $user->id), [], AdminAccountRules::profileAttributes());
        $action->execute($user, UpdateAdminProfileDTO::fromArray($validated['formProfile']));

        return MutationResultResource::of(AdminSystemSettingsResource::profile($user->refresh()));
    }

    public function updateActivationLimits(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(AdminSystemSettingsRules::activationLimits(), [], AdminSystemSettingsRules::activationLimitsAttributes());
        $saved = $settings->updateActivationLimits(UpdateActivationLimitSettingsDTO::fromArray($validated['formActivationLimits']));

        return MutationResultResource::of(AdminSystemSettingsResource::activationLimits($saved));
    }

    /**
     * PUT /api/admin/settings/theme — the signed-in admin's portal theme. Applied on the page already; answers the saved theme.
     */
    public function updateTheme(Request $request): JsonResponse
    {
        $user = $this->admin();
        Gate::authorize('update', $user);

        $validated = $request->validate(AdminSystemSettingsRules::theme());
        $user->forceFill(['admin_panel_theme' => $validated['theme']])->save();

        return MutationResultResource::of(['theme' => (string) $user->admin_panel_theme]);
    }

    public function updatePassword(Request $request, UserService $users): JsonResponse
    {
        $user = $this->admin();
        Gate::authorize('updatePassword', $user);

        try {
            PasswordChangeGuard::check($user->id);
        } catch (PasswordChangeRateLimitException $e) {
            abort(429, $e->getMessage());
        }

        $validated = $request->validate(AdminAccountRules::password(), [], AdminAccountRules::passwordAttributes());
        $users->updatePassword($user, UpdateAuthenticatedUserPasswordDTO::fromArray($validated['formPassword']));

        return MutationResultResource::updated();
    }

    public function downloadDatabaseBackup(GenerateManualDatabaseBackupAction $action): StreamedResponse
    {
        Gate::authorize('downloadDatabaseBackup');

        try {
            return $action->execute((int) Auth::id());
        } catch (BackupFailedException $e) {
            Log::error('Admin manual database backup failed', [
                'error' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
            ]);

            abort(500, 'Could not generate the encrypted backup. Check server logs and try again.');
        } catch (Throwable $e) {
            report($e);
            Log::error('Admin manual database backup failed', [
                'error' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
            ]);

            abort(500, 'Something went wrong while generating the backup. Please try again.');
        }
    }

    private function admin(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
