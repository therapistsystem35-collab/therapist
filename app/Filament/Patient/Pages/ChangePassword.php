<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Users\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ChangePassword extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected string $view = 'filament.patient.pages.change-password';

    protected static ?string $title = 'Change Password';

    protected static string|\UnitEnum|null $navigationGroup = 'Account';

    protected static ?int $navigationSort = 10;

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
    }

    public function savePassword(): void
    {
        $this->validate([
            'currentPassword'         => ['required', 'string'],
            'newPassword'             => ['required', 'string', Password::min(8)],
            'newPasswordConfirmation' => ['required', 'string', 'same:newPassword'],
        ]);

        /** @var User $user */
        $user = auth()->user();

        if (! Hash::check($this->currentPassword, $user->password)) {
            $this->addError('currentPassword', 'The current password is incorrect.');

            return;
        }

        $user->update([
            'password' => $this->newPassword,
            'is_temporary_password' => false,
        ]);

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);

        Notification::make()
            ->title('Password updated successfully.')
            ->success()
            ->send();
    }
}
