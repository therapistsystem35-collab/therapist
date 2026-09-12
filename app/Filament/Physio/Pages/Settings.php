<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Therapists\Actions\CreateTherapistLocationAction;
use App\Domains\Therapists\Actions\DeleteTherapistLocationAction;
use App\Domains\Therapists\Actions\SetDefaultTherapistLocationAction;
use App\Domains\Therapists\Actions\UpdateTherapistLocationAction;
use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Interface\Services\IDeviceSessionService;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\Exceptions\CannotDeleteDefaultLocationException;
use App\Domains\Therapists\Exceptions\CannotDeleteLastLocationException;
use App\Domains\Therapists\Exceptions\LocationHasFutureAppointmentsException;
use App\Domains\Therapists\Interface\Services\ITherapistLocationService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\Actions\UpdateTherapistReminderDisplayNameAction;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderDisplayNameData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Users\Actions\UpdateAuthenticatedUserPasswordAction;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\Users\Support\PasswordChangeGuard;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @property string $formCurrency */
class Settings extends Page
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 920;

    protected static string|\UnitEnum|null $navigationGroup = 'Account';

    protected string $view = 'filament.physio.pages.settings';

    public string $activeTab = 'profile';

    public string $formCurrency = 'USD';

    public string $formLbpRate = '90,000';

    public string $formTimezone = TherapistTimezone::DEFAULT;

    /** @var array{first_name: string, middle_name: string, last_name: string, email: string, phone: string, gender: string} */
    public array $formProfile = [
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'gender' => '',
    ];

    /** @var array{current_password: string, new_password: string, confirm_password: string} */
    public array $formSecurity = [
        'current_password' => '',
        'new_password' => '',
        'confirm_password' => '',
    ];

    /** @var array{name: string, address: string, phone: string, maps_url: string, is_default: bool} */
    public array $formLocation = [
        'name' => '',
        'address' => '',
        'phone' => '',
        'maps_url' => '',
        'is_default' => false,
    ];

    public ?int $editingLocationId = null;

    public ?int $previewLocationId = null;

    /** @var array{name: string, address: string, phone: string, maps_url: string} */
    public array $formPreviewLocation = [
        'name' => '',
        'address' => '',
        'phone' => '',
        'maps_url' => '',
    ];

    public string $formReminderDisplayName = '';

    public string $previewReminderLocationLine = '';

    public string $previewReminderPhoneLine = '';

    public string $previewReminderTherapistName = '';

    public string $formReminderMode = 'relative';

    private const REMINDER_PREVIEW_SAMPLE_LOCATION = '123 Hamra Street, Beirut';

    private const REMINDER_PREVIEW_SAMPLE_PHONE = '+961 70 111 111';

    public string $formReminderTime = '';

    protected IStorageService $storageService;

    protected IDeviceSessionService $deviceSessionService;

    protected IFeatureAccessService $featureAccessService;

    public function boot(
        IStorageService $storageService,
        IDeviceSessionService $deviceSessionService,
        IFeatureAccessService $featureAccessService,
    ): void {
        $this->storageService = $storageService;
        $this->deviceSessionService = $deviceSessionService;
        $this->featureAccessService = $featureAccessService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->activeTab = $this->settingsTabFromSection(request()->query('section'));
        $this->formProfile = $this->profileFormFromUser(Auth::user());
        $this->formCurrency = Auth::user()?->therapistProfile?->currency ?? 'USD';
        $this->formLbpRate = $this->formatLbpRateForDisplay(
            Auth::user()?->therapistProfile?->lbp_rate ?? 90000.0
        );
        $profile = Auth::user()?->therapistProfile;
        $this->formTimezone = $profile instanceof TherapistProfile
            ? TherapistTimezone::current($profile)
            : TherapistTimezone::DEFAULT;

        if ($this->appointmentRemindersEnabled()) {
            $this->syncPreviewLocationFormFromSelected();
            $this->syncReminderDisplayNameForm();
            $this->syncReminderTimingForm();
        }
    }

    public function appointmentRemindersEnabled(): bool
    {
        $userId = Auth::id();

        if ($userId === null) {
            return false;
        }

        return $this->featureAccessService->hasAutomation((int) $userId);
    }

    public function getTitle(): string
    {
        return 'Settings';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function saveCurrency(UpdateTherapistCurrencyAction $action): void
    {
        $this->validate(
            [
                'formLbpRate' => ['required', 'string'],
            ],
        );

        $parsedRate = $this->parseLbpRateInput($this->formLbpRate);

        if (! is_finite($parsedRate) || $parsedRate < 1) {
            throw ValidationException::withMessages([
                'formLbpRate' => 'The LBP rate must be a valid whole number of at least 1.',
            ]);
        }

        $parsedRate = (float) (int) round($parsedRate);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        $currentCurrency = $user->therapistProfile->currency ?? 'USD';

        try {
            $profile = $action->execute(new UpdateTherapistCurrencyData(
                therapistUserId: (int) $user->id,
                currency: $currentCurrency,
                lbpRate: $parsedRate,
            ));

            $this->formCurrency = $profile->currency ?? $currentCurrency;
            $this->formLbpRate = $this->formatLbpRateForDisplay($profile->lbp_rate ?? $parsedRate);

            Notification::make()
                ->title('LBP rate saved successfully')
                ->success()
                ->send();

            $this->dispatch('close-physio-settings-save-confirm-modal');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Physio settings currency save failed', ['exception' => $e]);

            Notification::make()
                ->title('Currency save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function saveTimezone(UpdateTherapistTimezoneAction $action): void
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        try {
            $this->validate($this->timezoneRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $profile = $action->execute(new UpdateTherapistTimezoneData(
                therapistUserId: (int) $user->id,
                timezone: $this->formTimezone,
            ));

            $this->formTimezone = TherapistTimezone::current($profile);

            Notification::make()
                ->title('Practice time zone saved')
                ->body('New bookings will use this time zone. Existing appointments stay on the zone they were booked in.')
                ->success()
                ->send();

            $this->dispatch('close-physio-settings-save-confirm-modal');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Physio settings timezone save failed', ['exception' => $e]);

            Notification::make()
                ->title('Time zone save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function updated(string $propertyName): void
    {
        if ($propertyName === 'previewLocationId') {
            $this->syncPreviewLocationFormFromSelected();

            return;
        }

        if ($propertyName === 'formTimezone') {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->timezoneRules(),
                    $this->messages(),
                    $this->validationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return;
        }

        if ($propertyName === 'formLbpRate') {
            if (trim($this->formLbpRate) !== '') {
                $parsedRate = $this->parseLbpRateInput($this->formLbpRate);

                if (is_finite($parsedRate) && $parsedRate >= 1) {
                    $this->formLbpRate = $this->formatLbpRateForDisplay($parsedRate);
                }
            }

            return;
        }

        foreach (['formProfile.', 'formSecurity.', 'formLocation.', 'formPreviewLocation.'] as $prefix) {
            if (! str_starts_with($propertyName, $prefix)) {
                continue;
            }

            $rules = match (true) {
                str_starts_with($propertyName, 'formLocation.') => $this->locationRules(),
                str_starts_with($propertyName, 'formPreviewLocation.') => $this->previewLocationRules(),
                default => $this->rules(),
            };

            try {
                $this->validateOnly($propertyName, $rules, $this->messages(), $this->validationAttributes());
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return;
        }

        if ($propertyName === 'formReminderDisplayName') {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->reminderDisplayNameRules(),
                    $this->messages(),
                    $this->validationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return;
        }

        if ($propertyName === 'formReminderMode' || $propertyName === 'formReminderTime') {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->reminderTimingRules(),
                    $this->messages(),
                    $this->validationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }
        }
    }

    public function selectReminderMode(string $mode): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        if (ReminderMode::tryFrom($mode) === null || $mode === $this->formReminderMode) {
            return;
        }

        $this->formReminderMode = $mode;

        try {
            $this->validateOnly(
                'formReminderMode',
                $this->reminderTimingRules(),
                $this->messages(),
                $this->validationAttributes(),
            );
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
            ...$this->profileRules(),
            ...$this->securityRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'formProfile.email.unique' => 'This email is already registered.',
            'formProfile.phone.unique' => 'This phone number is already registered.',
            'formProfile.phone.regex' => PhoneNumberRules::invalidMessage(),
            'formReminderTime.required_if' => 'A reminder time is required when using a fixed daily time.',
            'formReminderTime.regex' => 'Use a valid 24-hour time (HH:MM).',
            'formTimezone.in' => 'Please select a valid time zone.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'formProfile.first_name' => 'first name',
            'formProfile.middle_name' => 'middle name',
            'formProfile.last_name' => 'last name',
            'formProfile.email' => 'email',
            'formProfile.phone' => 'phone',
            'formProfile.gender' => 'gender',
            'formSecurity.current_password' => 'current password',
            'formSecurity.new_password' => 'new password',
            'formSecurity.confirm_password' => 'password confirmation',
            'formLocation.name' => 'location name',
            'formLocation.address' => 'location address',
            'formLocation.phone' => 'location phone',
            'formLocation.maps_url' => 'Google Maps link',
            'formLocation.is_default' => 'default location',
            'formPreviewLocation.address' => 'preview location',
            'formPreviewLocation.phone' => 'preview phone',
            'formPreviewLocation.maps_url' => 'preview Google Maps link',
            'formReminderDisplayName' => 'reminder display name',
            'formReminderMode' => 'reminder mode',
            'formReminderTime' => 'reminder time',
            'formTimezone' => 'practice time zone',
        ];
    }

    public function saveProfile(UpdateAuthenticatedUserProfileAction $action): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->authorize('updateProfile', $user);
        $this->formProfile['phone'] = app(PhoneE164Normalizer::class)->format($this->formProfile['phone'] ?? '') ?? (string) ($this->formProfile['phone'] ?? '');

        try {
            $this->validate($this->profileRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $updated = $action->execute(
                $user,
                UpdateAuthenticatedUserProfileDTO::fromArray($this->formProfile),
            );

            $this->formProfile = $this->profileFormFromUser($updated);
            $this->notifyProfileSaved();
        } catch (Throwable $e) {
            $this->notifyProfileSaveFailed($e);
        }
    }

    public function saveSecurity(UpdateAuthenticatedUserPasswordAction $action): void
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
            $this->validate($this->securityRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute(
                $user,
                UpdateAuthenticatedUserPasswordDTO::fromArray([
                    'password' => $this->formSecurity['new_password'],
                    'confirm_password' => $this->formSecurity['confirm_password'],
                ]),
            );

            $this->resetFormSecurity();
            $this->notifyPasswordChanged();
            $this->dispatch('close-physio-password-confirm-modal');
        } catch (Throwable $e) {
            $this->notifySaveFailed($e);
        }
    }

    public function revokeDevice(int $fingerprintId, RevokeDeviceSessionAction $action): void
    {
        /** @var User $user */
        $user = Auth::user();

        try {
            $action->execute($user, $fingerprintId, session()->getId());

            Notification::make()
                ->title('Device logged out')
                ->body('That device has been signed out and its slot is now free.')
                ->success()
                ->send();
        } catch (DeviceSessionNotRevocableException $e) {
            Notification::make()
                ->title('Unable to log out that device')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } catch (Throwable $e) {
            Log::error('Physio settings device revoke failed', ['exception' => $e]);

            Notification::make()
                ->title('Something went wrong')
                ->body('Please try again.')
                ->danger()
                ->send();
        }

        $this->dispatch('close-physio-devices-revoke-confirm-modal');
    }

    /**
     * @param  array<string, mixed>  $clientLocation
     */
    public function saveLocationFromClient(?int $locationId, array $clientLocation): void
    {
        $this->editingLocationId = ($locationId !== null && $locationId > 0) ? $locationId : null;
        $this->formLocation = [
            'name' => trim((string) ($clientLocation['name'] ?? '')),
            'address' => (string) ($clientLocation['address'] ?? ''),
            'phone' => (string) ($clientLocation['phone'] ?? ''),
            'maps_url' => (string) ($clientLocation['maps_url'] ?? ''),
            'is_default' => (bool) ($clientLocation['is_default'] ?? false),
        ];
        $this->resetValidation();

        $this->saveLocation(
            app(CreateTherapistLocationAction::class),
            app(UpdateTherapistLocationAction::class),
        );
    }

    public function saveLocation(
        CreateTherapistLocationAction $createAction,
        UpdateTherapistLocationAction $updateAction,
    ): void {
        /** @var User $user */
        $user = Auth::user();
        $profile = $user->therapistProfile;

        if ($profile === null) {
            $this->notifyLocationSaveFailed();

            return;
        }

        try {
            $this->validate($this->locationRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $data = new TherapistLocationData(
            name: (string) $this->formLocation['name'],
            address: $this->formLocation['address'] !== '' ? (string) $this->formLocation['address'] : null,
            phone: $this->formLocation['phone'] !== '' ? (string) $this->formLocation['phone'] : null,
            isDefault: (bool) $this->formLocation['is_default'],
            mapsUrl: $this->formLocation['maps_url'] !== '' ? (string) $this->formLocation['maps_url'] : null,
        );

        try {
            $savedPreviewLocationId = null;

            if ($this->editingLocationId !== null) {
                $location = $this->locationForCurrentTherapist($this->editingLocationId);

                if ($location === null) {
                    $this->notifyLocationNotFound();

                    return;
                }

                $updateAction->execute($location, $data);
                $savedPreviewLocationId = $this->editingLocationId;
                $title = 'Location updated';
            } else {
                $created = $createAction->execute((int) $profile->id, $data);
                $savedPreviewLocationId = (int) $created->id;
                $title = 'Location added';
            }

            $this->resetLocationForm();
            $this->refreshTherapistProfileRelations();

            if ($savedPreviewLocationId !== null) {
                $this->previewLocationId = $savedPreviewLocationId;
            }

            $this->syncPreviewLocationFormFromSelected();

            Notification::make()
                ->title($title)
                ->body($this->appointmentRemindersEnabled()
                    ? 'Appointment location details are ready for reminder previews.'
                    : 'This location is ready for clinic appointments.')
                ->success()
                ->send();

            $this->dispatch('close-physio-location-form-modal');
        } catch (Throwable $e) {
            Log::error('Physio settings location save failed', ['exception' => $e]);
            $this->notifyLocationSaveFailed();
        }
    }

    public function deleteLocation(int $locationId, DeleteTherapistLocationAction $action): void
    {
        $location = $this->locationForCurrentTherapist($locationId);

        if ($location === null) {
            $this->notifyLocationNotFound();

            return;
        }

        try {
            $action->execute($location);

            if ($this->previewLocationId === $locationId) {
                $this->previewLocationId = null;
            }

            $this->refreshTherapistProfileRelations();
            $this->syncPreviewLocationFormFromSelected();

            Notification::make()
                ->title('Location deleted')
                ->body('That location is no longer available for clinic appointments.')
                ->success()
                ->send();

            $this->dispatch('close-physio-location-delete-confirm-modal');
        } catch (CannotDeleteLastLocationException|CannotDeleteDefaultLocationException|LocationHasFutureAppointmentsException $e) {
            $this->notifyLocationDeleteBlocked($e);
        } catch (Throwable $e) {
            Log::error('Physio settings location delete failed', ['exception' => $e]);

            Notification::make()
                ->title('Location delete failed')
                ->body('Something went wrong while deleting this location. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function setDefaultLocation(int $locationId, SetDefaultTherapistLocationAction $action): void
    {
        $location = $this->locationForCurrentTherapist($locationId);

        if ($location === null) {
            $this->notifyLocationNotFound();

            return;
        }

        try {
            $action->execute($location);
            $this->previewLocationId = $locationId;
            $this->refreshTherapistProfileRelations();
            $this->syncPreviewLocationFormFromSelected();

            Notification::make()
                ->title('Default location updated')
                ->body($this->appointmentRemindersEnabled()
                    ? 'New clinic appointments and previews now use this location first.'
                    : 'New clinic appointments now use this location first.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Log::error('Physio settings default location update failed', ['exception' => $e]);

            Notification::make()
                ->title('Default location update failed')
                ->body('Something went wrong while changing the default location. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function savePreviewLocationDetails(UpdateTherapistLocationAction $action): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        $location = $this->selectedPreviewLocation();

        if ($location === null) {
            $this->notifyLocationNotFound();

            return;
        }

        try {
            $this->validate($this->previewLocationRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $action->execute($location, new TherapistLocationData(
                name: (string) $location->name,
                address: $this->formPreviewLocation['address'] !== '' ? (string) $this->formPreviewLocation['address'] : null,
                phone: $this->formPreviewLocation['phone'] !== '' ? (string) $this->formPreviewLocation['phone'] : null,
                isDefault: (bool) $location->is_default,
                mapsUrl: $this->formPreviewLocation['maps_url'] !== '' ? (string) $this->formPreviewLocation['maps_url'] : null,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncPreviewLocationFormFromSelected();

            Notification::make()
                ->title('Preview location saved')
                ->body('The location card and reminder preview now use the updated details.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Log::error('Physio settings preview location save failed', ['exception' => $e]);
            $this->notifyLocationSaveFailed();
        }
    }

    public function saveReminderDisplayName(UpdateTherapistReminderDisplayNameAction $action): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        try {
            $this->validate($this->reminderDisplayNameRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        try {
            $profile = $action->execute(new UpdateTherapistReminderDisplayNameData(
                therapistUserId: (int) $user->id,
                reminderDisplayName: $this->formReminderDisplayName,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncReminderDisplayNameForm();

            Notification::make()
                ->title('Reminder name saved')
                ->body('WhatsApp reminders will use this name unless you clear the override.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Log::error('Physio settings reminder display name save failed', ['exception' => $e]);

            Notification::make()
                ->title('Reminder name save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function saveReminderTiming(UpdateTherapistReminderTimingAction $action): void
    {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        try {
            $this->validate($this->reminderTimingRules(), $this->messages(), $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $mode = ReminderMode::tryFrom($this->formReminderMode);

        if ($mode === null) {
            throw ValidationException::withMessages([
                'formReminderMode' => 'Select a valid reminder mode.',
            ]);
        }

        try {
            $profile = $action->execute(new UpdateTherapistReminderTimingData(
                therapistUserId: (int) $user->id,
                reminderMode: $mode,
                reminderTime: $this->formReminderTime !== '' ? $this->formReminderTime : null,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncReminderTimingFormFromProfile($profile);

            Notification::make()
                ->title('Reminder timing saved')
                ->body('Upcoming unsent reminders were updated to match this schedule.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Log::error('Physio settings reminder timing save failed', ['exception' => $e]);

            Notification::make()
                ->title('Reminder timing save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function saveReminderSettings(
        UpdateTherapistReminderDisplayNameAction $nameAction,
        UpdateTherapistReminderTimingAction $timingAction,
    ): void {
        abort_unless($this->appointmentRemindersEnabled(), 403);

        /** @var User $user */
        $user = Auth::user();

        if ($user->therapistProfile === null) {
            return;
        }

        try {
            $this->validate(
                [
                    ...$this->reminderDisplayNameRules(),
                    ...$this->reminderTimingRules(),
                ],
                $this->messages(),
                $this->validationAttributes(),
            );
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $mode = ReminderMode::tryFrom($this->formReminderMode);

        if ($mode === null) {
            throw ValidationException::withMessages([
                'formReminderMode' => 'Select a valid reminder mode.',
            ]);
        }

        try {
            $nameAction->execute(new UpdateTherapistReminderDisplayNameData(
                therapistUserId: (int) $user->id,
                reminderDisplayName: $this->formReminderDisplayName,
            ));

            $profile = $timingAction->execute(new UpdateTherapistReminderTimingData(
                therapistUserId: (int) $user->id,
                reminderMode: $mode,
                reminderTime: $this->formReminderTime !== '' ? $this->formReminderTime : null,
            ));

            $this->refreshTherapistProfileRelations();
            $this->syncReminderDisplayNameForm();
            $this->syncReminderTimingFormFromProfile($profile);

            Notification::make()
                ->title('Reminder settings saved')
                ->body('Your name and send time now apply to upcoming unsent WhatsApp reminders.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Log::error('Physio settings reminder settings save failed', ['exception' => $e]);

            Notification::make()
                ->title('Reminder settings save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    public function resetLocationForm(): void
    {
        $this->resetValidation();
        $this->editingLocationId = null;
        $this->formLocation = [
            'name' => '',
            'address' => '',
            'phone' => '',
            'maps_url' => '',
            'is_default' => false,
        ];
    }

    public function resetFormSecurity(): void
    {
        $this->resetValidation();
        $this->formSecurity = [
            'current_password' => '',
            'new_password' => '',
            'confirm_password' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profileRules(): array
    {
        /** @var User $user */
        $user = Auth::user();

        return [
            'formProfile.first_name' => ['required', 'string', 'min:1', 'max:100'],
            'formProfile.middle_name' => ['nullable', 'string', 'max:100'],
            'formProfile.last_name' => ['required', 'string', 'min:1', 'max:100'],
            'formProfile.email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'formProfile.phone' => array_merge(
                PhoneNumberRules::required(),
                [
                    'max:20',
                    Rule::unique('users', 'phone')->ignore($user->id),
                ],
            ),
            'formProfile.gender' => ['required', 'string', Rule::in(['male', 'female'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function securityRules(): array
    {
        return [
            'formSecurity.current_password' => ['required', 'string', 'current_password'],
            'formSecurity.new_password' => ['required', 'string', Password::default()],
            'formSecurity.confirm_password' => ['required', 'string', 'same:formSecurity.new_password'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function locationRules(): array
    {
        return [
            'formLocation.name' => ['required', 'string', 'min:2', 'max:120'],
            'formLocation.address' => ['nullable', 'string', 'max:500'],
            'formLocation.phone' => ['nullable', 'string', 'max:40'],
            'formLocation.maps_url' => ['nullable', 'url', 'max:2048'],
            'formLocation.is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function previewLocationRules(): array
    {
        return [
            'formPreviewLocation.address' => ['nullable', 'string', 'max:500'],
            'formPreviewLocation.phone' => ['nullable', 'string', 'max:40'],
            'formPreviewLocation.maps_url' => ['nullable', 'url', 'max:2048'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reminderDisplayNameRules(): array
    {
        return [
            'formReminderDisplayName' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reminderTimingRules(): array
    {
        return [
            'formReminderMode' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (ReminderMode $mode): string => $mode->value,
                    ReminderMode::cases(),
                )),
            ],
            'formReminderTime' => [
                'required_if:formReminderMode,'.ReminderMode::FixedTime->value,
                'nullable',
                'string',
                'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function timezoneRules(): array
    {
        return [
            'formTimezone' => ['required', 'string', Rule::in(TherapistTimezone::identifiers())],
        ];
    }

    public function upcomingScheduledAppointmentCount(): int
    {
        $userId = (int) (Auth::id() ?? 0);

        if ($userId === 0) {
            return 0;
        }

        return app(IAppointmentRepository::class)->countForRange(
            therapistId: $userId,
            start: now()->toDateString(),
            end: now()->copy()->addYears(10)->toDateString(),
            status: AppointmentStatus::Scheduled->value,
        );
    }

    private function formatLbpRateForDisplay(float|string|null $value): string
    {
        return number_format((int) round((float) ($value ?? 0)), 0, '.', ',');
    }

    private function parseLbpRateInput(string $value): float
    {
        $normalized = trim(preg_replace('/\s+/u', '', $value) ?? $value);

        if ($normalized === '') {
            return 0.0;
        }

        // Drop decimal fractions — rates are whole L.L amounts (e.g. 89,500 not 89,500.000).
        if (str_contains($normalized, '.')) {
            [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
            $normalized = preg_match('/^0+$/', $fraction) === 1 ? $whole : $normalized;
        }

        // Commas are thousand separators (e.g. 89,500 → 89500).
        $normalized = str_replace(',', '', $normalized);

        // European-style thousands with dots (e.g. 89.500 → 89500).
        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $normalized) === 1) {
            $normalized = str_replace('.', '', $normalized);
        }

        if (! is_numeric($normalized)) {
            return NAN;
        }

        return (float) (int) round((float) $normalized);
    }

    /**
     * @return array{first_name: string, middle_name: string, last_name: string, email: string, phone: string, gender: string}
     */
    private function profileFormFromUser(User $user): array
    {
        $gender = strtolower((string) ($user->gender ?? ''));

        return [
            'first_name' => (string) $user->first_name,
            'middle_name' => (string) ($user->middle_name ?? ''),
            'last_name' => (string) $user->last_name,
            'email' => (string) $user->email,
            'phone' => (string) ($user->phone ?? ''),
            'gender' => in_array($gender, ['male', 'female'], true) ? $gender : '',
        ];
    }

    private function notifyProfileSaved(): void
    {
        Notification::make()
            ->title('Profile saved successfully')
            ->success()
            ->send();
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

    private function notifyProfileSaveFailed(Throwable $e): void
    {
        Log::error('Physio settings profile save failed', ['exception' => $e]);

        Notification::make()
            ->title('Profile save failed')
            ->body('Something went wrong while saving your profile. Please try again.')
            ->danger()
            ->send();
    }

    private function notifySaveFailed(Throwable $e): void
    {
        Log::error('Physio settings password change failed', ['exception' => $e]);

        Notification::make()
            ->title('Password change failed')
            ->body('Something went wrong while updating your password. Please try again.')
            ->danger()
            ->send();
    }

    private function notifyLocationNotFound(): void
    {
        Notification::make()
            ->title('Location not found')
            ->body('That location is no longer available for this account.')
            ->danger()
            ->send();
    }

    private function notifyLocationSaveFailed(): void
    {
        Notification::make()
            ->title('Location save failed')
            ->body('Something went wrong while saving this appointment location. Please try again.')
            ->danger()
            ->send();
    }

    private function notifyLocationDeleteBlocked(Throwable $e): void
    {
        $body = match (true) {
            $e instanceof CannotDeleteLastLocationException => $this->appointmentRemindersEnabled()
                ? 'Keep at least one clinic location on file for appointment reminders.'
                : 'Keep at least one clinic location on file.',
            $e instanceof CannotDeleteDefaultLocationException => 'Make another location the default before deleting this one.',
            $e instanceof LocationHasFutureAppointmentsException => 'This location has future appointments. Move or cancel those appointments first.',
            default => $e->getMessage(),
        };

        Notification::make()
            ->title('Location cannot be deleted')
            ->body($body)
            ->danger()
            ->send();
    }

    private function settingsTabFromSection(mixed $section): string
    {
        return match ($section) {
            'account', 'profile' => 'profile',
            'security' => 'security',
            'appointment' => 'appointment',
            default => 'profile',
        };
    }

    private function locationForCurrentTherapist(int $locationId): ?TherapistLocation
    {
        $location = app(ITherapistLocationService::class)->find($locationId);
        $profileId = Auth::user()?->therapistProfile?->id;

        if ($location === null || $profileId === null || (int) $location->therapist_profile_id !== (int) $profileId) {
            return null;
        }

        return $location;
    }

    private function refreshTherapistProfileRelations(): void
    {
        Auth::user()?->load('therapistProfile.locations');
    }

    private function selectedPreviewLocation(): ?TherapistLocation
    {
        $locations = $this->currentLocations();

        if ($locations->isEmpty()) {
            return null;
        }

        $location = $this->previewLocationId !== null
            ? $locations->firstWhere('id', $this->previewLocationId)
            : $locations->firstWhere('is_default', true);

        return $location ?? $locations->first();
    }

    private function syncPreviewLocationFormFromSelected(): void
    {
        $location = $this->selectedPreviewLocation();

        if ($location === null) {
            $this->previewLocationId = null;
            $this->formPreviewLocation = [
                'name' => '',
                'address' => '',
                'phone' => '',
                'maps_url' => '',
            ];
            $this->previewReminderLocationLine = '';
            $this->previewReminderPhoneLine = '';

            return;
        }

        $this->previewLocationId = (int) $location->id;
        $this->formPreviewLocation = [
            'name' => (string) $location->name,
            'address' => (string) ($location->address ?? ''),
            'phone' => (string) ($location->phone ?? ''),
            'maps_url' => (string) ($location->maps_url ?? ''),
        ];
        $this->previewReminderLocationLine = $this->reminderLocationLineForUi($location);
        $this->previewReminderPhoneLine = $this->reminderPhoneLineForUi($location);
    }

    public function reminderLocationLineForUi(TherapistLocation $location): string
    {
        $line = $location->formattedReminderLocationLine();

        return $line === 'Clinic location' ? 'Not set' : $line;
    }

    public function reminderPhoneLineForUi(TherapistLocation $location): string
    {
        $phone = trim((string) ($location->phone ?? ''));

        if ($phone === '') {
            return 'Not set';
        }

        return app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($phone);
    }

    public function reminderTherapistNameForUi(): string
    {
        return $this->resolvedReminderTherapistNameForUi();
    }

    private function syncReminderDisplayNameForm(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        $profile = $user?->therapistProfile;

        if ($profile === null) {
            $this->formReminderDisplayName = '';
            $this->previewReminderTherapistName = 'Therapist';

            return;
        }

        $profile->loadMissing('user');
        $this->formReminderDisplayName = $profile->reminderDisplayName();
        $this->previewReminderTherapistName = $this->resolvedReminderTherapistNameForUi();
    }

    private function resolvedReminderTherapistNameForUi(): string
    {
        /** @var User|null $user */
        $user = Auth::user();
        $profile = $user?->therapistProfile;

        if ($profile === null) {
            return 'Therapist';
        }

        $override = trim($profile->reminderDisplayName());

        if ($override !== '') {
            return $override;
        }

        $fullName = trim((string) $user?->fullName());

        return $fullName !== '' ? $fullName : 'Therapist';
    }

    private function syncReminderTimingForm(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        $profile = $user?->therapistProfile;

        if ($profile === null) {
            $this->formReminderMode = ReminderMode::Relative->value;
            $this->formReminderTime = '';

            return;
        }

        $this->syncReminderTimingFormFromProfile($profile);
    }

    private function syncReminderTimingFormFromProfile(TherapistProfile $profile): void
    {
        $mode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;

        $this->formReminderMode = $mode->value;
        $this->formReminderTime = $this->formatReminderTimeForForm(
            is_string($profile->reminder_time) ? $profile->reminder_time : null,
        );
    }

    private function formatReminderTimeForForm(?string $time): string
    {
        $trimmed = trim((string) ($time ?? ''));

        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^(\d{2}:\d{2})/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return $trimmed;
    }

    private function reminderTherapistName(): string
    {
        $trimmed = trim($this->formReminderDisplayName);

        if ($trimmed !== '') {
            return $trimmed;
        }

        $profile = Auth::user()?->therapistProfile;

        if ($profile !== null) {
            $profile->loadMissing('user');

            return $profile->reminderDisplayName();
        }

        $name = trim((string) Auth::user()?->fullName());

        return $name !== '' ? $name : 'Therapist';
    }

    private function currentLocations()
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return collect();
        }

        $user->load('therapistProfile.locations');

        return app(ITherapistLocationService::class)
            ->locationsForTherapistUser($user)
            ->sortByDesc('is_default')
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $therapistProfileId = auth()->user()->therapistProfile?->id;

        $storageStats = $therapistProfileId !== null
            ? $this->storageService->getStats($therapistProfileId)
            : null;

        $devices = $this->deviceSessionService->listForUser(
            (int) auth()->id(),
            session()->getId(),
        );

        $locations = $this->currentLocations();
        $defaultLocation = $locations->firstWhere('is_default', true);
        $previewLocation = $this->selectedPreviewLocation();

        $previewSampleStart = now((string) config('app.timezone'))->addDay()->setTime(14, 30);
        $previewSampleAppointmentDate = $previewSampleStart->format('M j, Y');
        $previewSampleAppointmentTime = $previewSampleStart->format('g:i A');

        $locationRowsById = $locations->mapWithKeys(static fn (TherapistLocation $location): array => [
            (string) $location->id => [
                'id' => (int) $location->id,
                'name' => (string) $location->name,
                'address' => (string) ($location->address ?? ''),
                'phone' => (string) ($location->phone ?? ''),
                'maps_url' => (string) ($location->maps_url ?? ''),
                'is_default' => (bool) $location->is_default,
            ],
        ])->all();

        return array_merge(parent::getViewData(), [
            'storageStats' => $storageStats,
            'devices' => $devices,
            'locations' => $locations,
            'locationRowsById' => $locationRowsById,
            'defaultLocation' => $defaultLocation,
            'previewLocation' => $previewLocation,
            'previewSampleAppointmentDate' => $previewSampleAppointmentDate,
            'previewSampleAppointmentTime' => $previewSampleAppointmentTime,
            'locationFormExampleAddress' => self::REMINDER_PREVIEW_SAMPLE_LOCATION,
            'locationFormExamplePhone' => self::REMINDER_PREVIEW_SAMPLE_PHONE,
            'reminderTherapistName' => $this->reminderTherapistName(),
            'appointmentRemindersEnabled' => $this->appointmentRemindersEnabled(),
            'timezonePickerOptions' => TherapistTimezone::pickerOptions(),
            'upcomingScheduledAppointmentCount' => $this->upcomingScheduledAppointmentCount(),
        ]);
    }

    protected static function accessibleWhenSubscriptionLocked(): bool
    {
        return true;
    }
}
