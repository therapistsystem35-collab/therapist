<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Users\Actions\UpdateAuthenticatedUserPasswordAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PasswordChangeGuard;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ManagesPhysioSettingsSecurity
{
    /** @var array{current_password: string, new_password: string, confirm_password: string} */
    public array $formSecurity = [
        'current_password' => '',
        'new_password' => '',
        'confirm_password' => '',
    ];

    protected function mountPhysioSettingsSecurity(): void
    {
        // Security form starts empty; nothing to hydrate on mount.
    }

    /**
     * Live validation for security-tab properties.
     * Host `updated()` should call this and stop when it returns true.
     */
    protected function handleSecurityPropertyUpdated(string $propertyName): bool
    {
        if (! str_starts_with($propertyName, 'formSecurity.')) {
            return false;
        }

        try {
            $this->validateOnly(
                $propertyName,
                $this->securityRules(),
                $this->securityMessages(),
                $this->securityValidationAttributes(),
            );
        } catch (ValidationException) {
            // Field-level errors only.
        }

        return true;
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
            $this->validate($this->securityRules(), $this->securityMessages(), $this->securityValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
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
    private function securityRules(): array
    {
        return [
            'formSecurity.current_password' => ['required', 'string', 'current_password'],
            'formSecurity.new_password' => ['required', 'string', Password::default()],
            'formSecurity.confirm_password' => ['required', 'string', 'same:formSecurity.new_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function securityMessages(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    private function securityValidationAttributes(): array
    {
        return [
            'formSecurity.current_password' => 'current password',
            'formSecurity.new_password' => 'new password',
            'formSecurity.confirm_password' => 'password confirmation',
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

    private function notifySaveFailed(Throwable $e): void
    {
        Log::error('Physio settings password change failed', ['exception' => $e]);

        Notification::make()
            ->title('Password change failed')
            ->body('Something went wrong while updating your password. Please try again.')
            ->danger()
            ->send();
    }
}
