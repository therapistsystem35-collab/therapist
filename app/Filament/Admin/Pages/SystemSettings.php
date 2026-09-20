<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Backup\Actions\GenerateManualDatabaseBackupAction;
use App\Core\Backup\Exceptions\BackupFailedException;
use App\Core\Logging\LogRedactor;
use App\Domains\Exercises\Actions\ImportExerciseLibraryAction;
use App\Domains\Exercises\DTO\ImportExerciseLibraryData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Actions\UpdateAdminProfileAction;
use App\Domains\Users\DTO\UpdateAdminProfileDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PasswordChangeGuard;
use App\Domains\Users\Support\UserCredentialGuard;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

class SystemSettings extends Page
{
    protected static ?string $slug = 'settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected string $view = 'filament.admin.pages.settings';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Settings';

    protected static ?int $navigationSort = 35;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /** @var array{maintenance_mode: bool, plans_purchase_enabled: bool, waiting_list_enabled: bool, whatsapp_reminders_enabled: bool} */
    public array $formGeneral = [
        'maintenance_mode' => false,
        'plans_purchase_enabled' => true,
        'waiting_list_enabled' => true,
        'whatsapp_reminders_enabled' => true,
    ];

    /** @var array{payment_reminder: bool, expiry_reminders: bool} */
    public array $formNotifications = [
        'payment_reminder' => true,
        'expiry_reminders' => true,
    ];

    /** @var array{activation_sends_per_therapist_per_hour: int, activation_sends_per_patient_per_15min: int} */
    public array $formActivationLimits = [
        'activation_sends_per_therapist_per_hour' => 30,
        'activation_sends_per_patient_per_15min' => 3,
    ];

    /** @var array{email: string, phone: string} */
    public array $formProfile = [
        'email' => '',
        'phone' => '',
    ];

    /** @var array{password: string, confirm_password: string} */
    public array $formPassword = [
        'password' => '',
        'confirm_password' => '',
    ];

    /** @var array{from_source_id: string, to_source_id: string} */
    public array $formImportRange = [
        'from_source_id' => '',
        'to_source_id' => '',
    ];

    public function mount(AdminSettingService $service): void
    {
        $row = $service->getOrCreate();

        $this->authorize('update', $row);

        $this->formGeneral = [
            'maintenance_mode' => (bool) $row->maintenance_mode,
            'plans_purchase_enabled' => (bool) $row->plans_purchase_enabled,
            'waiting_list_enabled' => (bool) $row->waiting_list_enabled,
            'whatsapp_reminders_enabled' => (bool) $row->whatsapp_reminders_enabled,
        ];

        $this->formNotifications = [
            'payment_reminder' => (bool) $row->payment_reminder,
            'expiry_reminders' => (bool) $row->expiry_reminders,
        ];

        $this->formActivationLimits = [
            'activation_sends_per_therapist_per_hour' => (int) $row->activation_sends_per_therapist_per_hour,
            'activation_sends_per_patient_per_15min' => (int) $row->activation_sends_per_patient_per_15min,
        ];

        /** @var User|null $user */
        $user = Auth::user();

        $this->formProfile = [
            'email' => (string) ($user?->email ?? ''),
            'phone' => (string) ($user?->phone ?? ''),
        ];
    }

    public function updated(string $propertyName): void
    {
        if (! str_starts_with($propertyName, 'formPassword.')) {
            return;
        }

        try {
            $this->validateOnly($propertyName, $this->passwordValidationRules(), [], $this->passwordValidationAttributes());
        } catch (ValidationException) {
            // Field-level errors only.
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...$this->generalValidationRules(),
            ...$this->notificationsValidationRules(),
            ...$this->activationLimitValidationRules(),
            ...$this->profileValidationRules(),
            ...$this->passwordValidationRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'formGeneral.maintenance_mode' => 'maintenance mode',
            'formGeneral.plans_purchase_enabled' => 'plans purchasing',
            'formGeneral.waiting_list_enabled' => 'waiting list homepage visibility',
            'formGeneral.whatsapp_reminders_enabled' => 'whatsapp reminders and activation messages',
            'formNotifications.payment_reminder' => 'payment reminders',
            'formNotifications.expiry_reminders' => 'expiry reminders',
            'formActivationLimits.activation_sends_per_therapist_per_hour' => 'activation sends per therapist per hour',
            'formActivationLimits.activation_sends_per_patient_per_15min' => 'activation sends per patient per 15 minutes',
            ...$this->profileValidationAttributes(),
            ...$this->passwordValidationAttributes(),
        ];
    }

    public function saveGeneral(AdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->generalValidationRules(), [], $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $service->updateGeneral(UpdateGeneralSettingsDTO::fromArray($this->formGeneral));
            $this->notifySaved('General settings');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function savePassword(UserService $action): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->authorize('updatePassword', $user);

        try {
            PasswordChangeGuard::check($user->id);
        } catch (PasswordChangeRateLimitException $e) {
            $this->notifyPasswordChangeRateLimited($e);

            return;
        }

        try {
            $this->validate($this->passwordValidationRules(), [], $this->passwordValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->updatePassword(
                $user,
                UpdateAuthenticatedUserPasswordDTO::fromArray($this->formPassword),
            );

            $this->resetFormPassword();
            $this->notifyPasswordChanged();
            $this->dispatch('close-admin-password-confirm-modal');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function resetFormPassword(): void
    {
        $this->resetValidation();
        $this->formPassword = [
            'password' => '',
            'confirm_password' => '',
        ];
    }

    public function saveProfile(UpdateAdminProfileAction $action): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->authorize('update', $user);

        try {
            $this->validate($this->profileValidationRules(), [], $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute($user, UpdateAdminProfileDTO::fromArray($this->formProfile));
            $this->notifySaved('Profile');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function saveNotifications(AdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->notificationsValidationRules(), [], $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $service->updateNotifications(UpdateNotificationSettingsDTO::fromArray($this->formNotifications));
            $this->notifySaved('Notifications');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function saveActivationLimits(AdminSettingService $service): void
    {
        $this->authorize('update', $service->getOrCreate());

        try {
            $this->validate($this->activationLimitValidationRules(), [], $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $service->updateActivationLimits(UpdateActivationLimitSettingsDTO::fromArray($this->formActivationLimits));
            $this->notifySaved('Activation limits');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function downloadDatabaseBackup(
        GenerateManualDatabaseBackupAction $action,
    ): ?StreamedResponse {
        $this->authorize('downloadDatabaseBackup');

        try {
            return $action->execute((int) Auth::id());
        } catch (BackupFailedException $e) {
            Notification::make()
                ->title('Database backup failed')
                ->body('Could not generate the encrypted backup. Check server logs and try again.')
                ->danger()
                ->send();

            Log::error('Admin manual database backup failed', [
                'error' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
            ]);

            return null;
        } catch (Throwable $e) {
            report($e);
            Notification::make()
                ->title('Database backup failed')
                ->body('Something went wrong while generating the backup. Please try again.')
                ->danger()
                ->send();

            Log::error('Admin manual database backup failed', [
                'error' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
            ]);

            return null;
        }
    }

    public function importExerciseLibrary(ImportExerciseLibraryAction $action): void
    {
        $this->authorize('create', Exercise::class);

        /** @var User $user */
        $user = Auth::user();

        try {
            $result = $action->execute(new ImportExerciseLibraryData(
                adminUserId: (int) $user->getKey(),
            ));
            $this->notifyImportQueued($result['queued_source_ids'], $result['queued_jobs']);
        } catch (Throwable $e) {
            $this->notifyImportFailed($e);
        }
    }

    public function importExerciseLibraryRange(ImportExerciseLibraryAction $action): void
    {
        $this->authorize('create', Exercise::class);

        try {
            $this->validate($this->importRangeValidationRules(), [], $this->importRangeValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $result = $action->execute(new ImportExerciseLibraryData(
                adminUserId: (int) $user->getKey(),
                fromSourceId: (int) $this->formImportRange['from_source_id'],
                toSourceId: (int) $this->formImportRange['to_source_id'],
            ));
            $this->resetImportRangeForm();
            $this->notifyImportQueued($result['queued_source_ids'], $result['queued_jobs']);
            $this->dispatch('close-admin-exercise-import-range-modal');
        } catch (InvalidArgumentException $e) {
            Notification::make()
                ->title('Invalid import range')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } catch (Throwable $e) {
            $this->notifyImportFailed($e);
        }
    }

    public function resetImportRangeForm(): void
    {
        $this->formImportRange = [
            'from_source_id' => '',
            'to_source_id' => '',
        ];
        $this->resetValidation([
            'formImportRange.from_source_id',
            'formImportRange.to_source_id',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function generalValidationRules(): array
    {
        return [
            'formGeneral.maintenance_mode' => ['boolean'],
            'formGeneral.plans_purchase_enabled' => ['boolean'],
            'formGeneral.waiting_list_enabled' => ['boolean'],
            'formGeneral.whatsapp_reminders_enabled' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function importRangeValidationRules(): array
    {
        return [
            'formImportRange.from_source_id' => ['required', 'integer', 'min:1'],
            'formImportRange.to_source_id' => [
                'required',
                'integer',
                'min:1',
                'gte:formImportRange.from_source_id',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function importRangeValidationAttributes(): array
    {
        return [
            'formImportRange.from_source_id' => 'from exercise id',
            'formImportRange.to_source_id' => 'to exercise id',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationsValidationRules(): array
    {
        return [
            'formNotifications.payment_reminder' => ['boolean'],
            'formNotifications.expiry_reminders' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activationLimitValidationRules(): array
    {
        return [
            'formActivationLimits.activation_sends_per_therapist_per_hour' => ['required', 'integer', 'min:1'],
            'formActivationLimits.activation_sends_per_patient_per_15min' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profileValidationRules(): array
    {
        return [
            'formProfile.email' => ['required', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule(Auth::id())],
            'formProfile.phone' => ['required', 'string', 'max:20', UserCredentialGuard::uniquePhoneRule(Auth::id())],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function profileValidationAttributes(): array
    {
        return [
            'formProfile.email' => 'email',
            'formProfile.phone' => 'phone number',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function passwordValidationRules(): array
    {
        return [
            'formPassword.password' => ['required', 'string', Password::default()],
            'formPassword.confirm_password' => ['required', 'string', 'same:formPassword.password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function passwordValidationAttributes(): array
    {
        return [
            'formPassword.password' => 'password',
            'formPassword.confirm_password' => 'password confirmation',
        ];
    }

    private function notifyPasswordChanged(): void
    {
        Notification::make()
            ->title('Password changed successfully')
            ->body('Use your new password the next time you sign in.')
            ->success()
            ->send();
    }

    private function notifyPasswordChangeRateLimited(PasswordChangeRateLimitException $e): void
    {
        Notification::make()
            ->title('Too many password change attempts')
            ->body($e->getMessage())
            ->danger()
            ->send();
    }

    private function notifySaved(string $section): void
    {
        Notification::make()
            ->title($section.' saved successfully')
            ->success()
            ->send();
    }

    private function notifyImportQueued(int $sourceIds, int $jobs): void
    {
        Notification::make()
            ->title('Exercise library import queued')
            ->body($sourceIds === 0
                ? 'No matching rows found for that selection.'
                : "Queued {$sourceIds} exercises across {$jobs} job(s). Already imported rows will be skipped.")
            ->success()
            ->send();
    }

    private function notifyImportFailed(Throwable $e): void
    {
        Log::error('Admin exercise library import failed', ['exception' => $e]);

        Notification::make()
            ->title('Import failed')
            ->body('Could not queue the exercise library import. Please try again.')
            ->danger()
            ->send();
    }

    private function notifyValidationFailure(ValidationException $e): void
    {
        $messages = collect($e->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the invalid fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function notifySaveFailed(Throwable $e): void
    {
        Log::error('Admin settings save failed', ['exception' => $e]);

        Notification::make()
            ->title('Save failed')
            ->body('Something went wrong while saving. Please try again.')
            ->danger()
            ->send();
    }
}
