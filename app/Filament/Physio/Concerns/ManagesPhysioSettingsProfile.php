<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\Actions\UpdateTherapistTitleAction;
use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Enums\TherapistTitle;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ManagesPhysioSettingsProfile
{
    public string $formCurrency = 'USD';

    public string $formLbpRate = '90,000';

    public string $formTimezone = TherapistTimezone::DEFAULT;

    /** @var array{title: string, first_name: string, middle_name: string, last_name: string, email: string, phone: string, gender: string} */
    public array $formProfile = [
        'title' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'gender' => '',
    ];

    protected StorageService $storageService;

    protected DeviceSessionService $deviceSessionService;

    protected function mountPhysioSettingsProfile(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->formProfile = $this->profileFormFromUser($user);
        $this->formCurrency = $user->therapistProfile?->currency ?? 'USD';
        $this->formLbpRate = $this->formatLbpRateForDisplay(
            $user->therapistProfile?->lbp_rate ?? 90000.0
        );
        $profile = $user->therapistProfile;
        $this->formTimezone = $profile instanceof TherapistProfile
            ? TherapistTimezone::current($profile)
            : TherapistTimezone::DEFAULT;
    }

    /**
     * Live validation / formatting for profile-tab properties.
     * Host `updated()` should call this and stop when it returns true.
     */
    protected function handleProfilePropertyUpdated(string $propertyName): bool
    {
        if ($propertyName === 'formTimezone') {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->timezoneRules(),
                    $this->profileMessages(),
                    $this->profileValidationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return true;
        }

        if ($propertyName === 'formLbpRate') {
            if (trim($this->formLbpRate) !== '') {
                $parsedRate = $this->parseLbpRateInput($this->formLbpRate);

                if (is_finite($parsedRate) && $parsedRate >= 1) {
                    $this->formLbpRate = $this->formatLbpRateForDisplay($parsedRate);
                }
            }

            return true;
        }

        if (str_starts_with($propertyName, 'formProfile.')) {
            try {
                $this->validateOnly(
                    $propertyName,
                    $this->profileRules(),
                    $this->profileMessages(),
                    $this->profileValidationAttributes(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return true;
        }

        return false;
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

        $this->authorize('update', $user->therapistProfile);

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
            report($e);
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
            $this->validate($this->timezoneRules(), $this->profileMessages(), $this->profileValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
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
                ->body('Appointment times are unchanged. Upcoming unsent reminders now follow this time zone.')
                ->success()
                ->send();

            $this->dispatch('physio-settings-timezone-updated');
            $this->dispatch('close-physio-settings-save-confirm-modal');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            Log::error('Physio settings timezone save failed', ['exception' => $e]);

            Notification::make()
                ->title('Time zone save failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    /**
     * For the save confirm dialog: how many Scheduled appointments the selected
     * zone would mark completed straight away, because under it they have
     * already ended.
     */
    public function timezoneChangeCompletionCount(RearmTherapistUpcomingRemindersAction $rearm): int
    {
        $userId = (int) (Auth::id() ?? 0);

        if ($userId === 0 || ! in_array($this->formTimezone, TherapistTimezone::identifiers(), true)) {
            return 0;
        }

        return $rearm->countCompletedByTimezoneChange($userId, $this->formTimezone);
    }

    public function saveProfile(UpdateAuthenticatedUserProfileAction $action): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->authorize('updateProfile', $user);
        $this->formProfile['phone'] = app(PhoneE164Normalizer::class)->format($this->formProfile['phone'] ?? '') ?? (string) ($this->formProfile['phone'] ?? '');

        try {
            $this->validate($this->profileRules(), $this->profileMessages(), $this->profileValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
            throw $e;
        }

        try {
            $updated = $action->execute(
                $user,
                UpdateAuthenticatedUserProfileDTO::fromArray($this->formProfile),
            );
            app(UpdateTherapistTitleAction::class)->execute((int) $user->id, $this->formProfile['title'] ?? null);
            $updated->unsetRelation('therapistProfile');

            $this->formProfile = $this->profileFormFromUser($updated);
            $this->notifyProfileSaved();
        } catch (Throwable $e) {
            $this->notifyProfileSaveFailed($e);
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
            report($e);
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
     * @return array<string, mixed>
     */
    protected function getProfileViewData(): array
    {
        $therapistProfileId = Auth::user()?->therapistProfile?->id;

        $storageStats = $therapistProfileId !== null
            ? $this->storageService->getStats($therapistProfileId)
            : null;

        $devices = $this->deviceSessionService->listForUser(
            (int) Auth::id(),
            session()->getId(),
        );

        $upcomingCount = 0;
        $userId = (int) (Auth::id() ?? 0);
        if ($userId > 0) {
            $today = app(IAppointmentClock::class)->todayFor($userId);
            $upcomingCount = app(AppointmentRepository::class)->countForRange(
                therapistId: $userId,
                start: $today->toDateString(),
                end: $today->addYears(10)->toDateString(),
                status: AppointmentStatus::Scheduled->value,
            );
        }

        return [
            'storageStats' => $storageStats,
            'devices' => $devices,
            'timezonePickerOptions' => TherapistTimezone::pickerOptions(),
            'upcomingScheduledAppointmentCount' => $upcomingCount,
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
            'formProfile.title' => ['nullable', 'string', Rule::in(array_column(TherapistTitle::cases(), 'value'))],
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
    private function timezoneRules(): array
    {
        return [
            'formTimezone' => ['required', 'string', Rule::in(TherapistTimezone::identifiers())],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function profileMessages(): array
    {
        return [
            'formProfile.email.unique' => 'This email is already registered.',
            'formProfile.phone.unique' => 'This phone number is already registered.',
            'formProfile.phone.regex' => PhoneNumberRules::invalidMessage(),
            'formTimezone.in' => 'Please select a valid time zone.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function profileValidationAttributes(): array
    {
        return [
            'formProfile.title' => 'title',
            'formProfile.first_name' => 'first name',
            'formProfile.middle_name' => 'middle name',
            'formProfile.last_name' => 'last name',
            'formProfile.email' => 'email',
            'formProfile.phone' => 'phone',
            'formProfile.gender' => 'gender',
            'formTimezone' => 'practice time zone',
        ];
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
     * @return array{title: string, first_name: string, middle_name: string, last_name: string, email: string, phone: string, gender: string}
     */
    private function profileFormFromUser(User $user): array
    {
        $gender = strtolower((string) ($user->gender ?? ''));

        return [
            'title' => (string) ($user->therapistProfile?->title ?? ''),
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

    private function notifyProfileSaveFailed(Throwable $e): void
    {
        report($e);
        Log::error('Physio settings profile save failed', ['exception' => $e]);

        Notification::make()
            ->title('Profile save failed')
            ->body('Something went wrong while saving your profile. Please try again.')
            ->danger()
            ->send();
    }
}
