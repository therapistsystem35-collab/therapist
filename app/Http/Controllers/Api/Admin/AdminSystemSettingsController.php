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
use App\Http\Data\Admin\Settings\ActivationLimitsData;
use App\Http\Data\Admin\Settings\AdminProfileData;
use App\Http\Data\Admin\Settings\AdminSystemSettingsData;
use App\Http\Data\Admin\Settings\GeneralSettingsData;
use App\Http\Data\Admin\Settings\NotificationSettingsData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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
    /** Longest a manual dump may hold the lock, if its worker dies before releasing it. */
    private const int BACKUP_LOCK_SECONDS = 900;

    public function show(AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        return new JsonResponse(['data' => AdminSystemSettingsData::forRow($row, $this->admin())]);
    }

    public function updateGeneral(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(AdminSystemSettingsRules::general(), [], AdminSystemSettingsRules::generalAttributes());
        $saved = $settings->updateGeneral(UpdateGeneralSettingsDTO::fromArray($validated));

        return MutationResultResource::of(GeneralSettingsData::forRow($saved)->toArray());
    }

    public function updateNotifications(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(UpdateNotificationSettingsRules::rules(), [], UpdateNotificationSettingsRules::attributes());
        $saved = $settings->updateNotifications(UpdateNotificationSettingsDTO::fromArray($validated));

        return MutationResultResource::of(NotificationSettingsData::forRow($saved)->toArray());
    }

    public function updateProfile(Request $request, UpdateAdminProfileAction $action): JsonResponse
    {
        $user = $this->admin();
        Gate::authorize('update', $user);

        $validated = $request->validate(AdminAccountRules::profile((int) $user->id), [], AdminAccountRules::profileAttributes());
        $action->execute($user, UpdateAdminProfileDTO::fromArray($validated));

        return MutationResultResource::of(AdminProfileData::forUser($user->refresh())->toArray());
    }

    public function updateActivationLimits(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate(AdminSystemSettingsRules::activationLimits(), [], AdminSystemSettingsRules::activationLimitsAttributes());
        $saved = $settings->updateActivationLimits(UpdateActivationLimitSettingsDTO::fromArray($validated));

        return MutationResultResource::of(ActivationLimitsData::forRow($saved)->toArray());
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
        $users->updatePassword($user, UpdateAuthenticatedUserPasswordDTO::fromArray($validated));

        return MutationResultResource::updated();
    }

    /**
     * A full copy of every patient record: the admin types their password again (a stolen session alone
     * is not enough), and one dump runs at a time (each holds a PHP worker and a pg_dump for its length).
     * The route throttle bounds password guessing.
     */
    public function downloadDatabaseBackup(Request $request, GenerateManualDatabaseBackupAction $action): StreamedResponse
    {
        Gate::authorize('downloadDatabaseBackup');
        $request->validate(AdminSystemSettingsRules::databaseBackup());

        $lock = Cache::lock('database-backup:manual', self::BACKUP_LOCK_SECONDS);
        abort_unless($lock->get(), 409, 'Another database backup is being prepared. Try again in a few minutes.');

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
        } finally {
            // The dump is on disk by now; streaming it to the browser needs no lock.
            $lock->release();
        }
    }

    private function admin(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
