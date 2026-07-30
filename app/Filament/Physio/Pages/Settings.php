<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Interface\Services\IDeviceSessionService;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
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
use UnitEnum;

/** @property string $formCurrency */
class Settings extends Page
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 920;

    protected string $view = 'filament.physio.pages.settings';

    public string $formCurrency = 'USD';

    public string $formLbpRate = '90,000';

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

    protected IStorageService $storageService;

    protected IDeviceSessionService $deviceSessionService;

    public function boot(IStorageService $storageService, IDeviceSessionService $deviceSessionService): void
    {
        $this->storageService = $storageService;
        $this->deviceSessionService = $deviceSessionService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->formProfile = $this->profileFormFromUser(Auth::user());
        $this->formCurrency = Auth::user()?->therapistProfile?->currency ?? 'USD';
        $this->formLbpRate = $this->formatLbpRateForDisplay(
            Auth::user()?->therapistProfile?->lbp_rate ?? 90000.0
        );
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
                'formCurrency' => ['required', 'string', Rule::in(['USD', 'LBP'])],
                'formLbpRate' => ['required', 'string'],
            ],
            [
                'formCurrency.in' => 'Please select a valid currency.',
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

        try {
            $profile = $action->execute(new UpdateTherapistCurrencyData(
                therapistUserId: (int) $user->id,
                currency: $this->formCurrency,
                lbpRate: $parsedRate,
            ));

            $this->formLbpRate = $this->formatLbpRateForDisplay($profile->lbp_rate ?? $parsedRate);

            Notification::make()
                ->title('Currency saved successfully')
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

    public function updated(string $propertyName): void
    {
        if ($propertyName === 'formLbpRate') {
            if (trim($this->formLbpRate) !== '') {
                $parsedRate = $this->parseLbpRateInput($this->formLbpRate);

                if (is_finite($parsedRate) && $parsedRate >= 1) {
                    $this->formLbpRate = $this->formatLbpRateForDisplay($parsedRate);
                }
            }

            return;
        }

        foreach (['formProfile.', 'formSecurity.'] as $prefix) {
            if (! str_starts_with($propertyName, $prefix)) {
                continue;
            }

            try {
                $this->validateOnly($propertyName, $this->rules(), $this->messages(), $this->validationAttributes());
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return;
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

        return array_merge(parent::getViewData(), [
            'storageStats' => $storageStats,
            'devices' => $devices,
        ]);
    }

    protected static function accessibleWhenSubscriptionLocked(): bool
    {
        return true;
    }
}
