<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Users\Actions\UpdateAuthenticatedUserPasswordAction;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PasswordChangeGuard;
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
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.physio.pages.settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public string $formCurrency = 'USD';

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

    public function boot(IStorageService $storageService): void
    {
        $this->storageService = $storageService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->formProfile  = $this->profileFormFromUser(Auth::user());
        $this->formCurrency = Auth::user()?->therapistProfile?->currency ?? 'USD';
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

    public function saveCurrency(): void
    {
        $this->validate(
            ['formCurrency' => ['required', 'string', Rule::in(['USD', 'LBP'])]],
            ['formCurrency.in' => 'Please select a valid currency.'],
        );

        /** @var User $user */
        $user    = Auth::user();
        $profile = $user->therapistProfile;

        if ($profile === null) {
            return;
        }

        try {
            $profile->update(['currency' => $this->formCurrency]);

            Notification::make()
                ->title('Currency saved successfully')
                ->success()
                ->send();

            $this->dispatch('close-physio-settings-save-confirm-modal');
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
            'formProfile.phone.regex' => 'Phone number must start with + followed by digits (e.g. +9613000001).',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationAttributes(): array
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
            'formProfile.phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^\+[1-9]\d{6,14}$/',
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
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

        return array_merge(parent::getViewData(), [
            'storageStats' => $storageStats,
        ]);
    }
}
