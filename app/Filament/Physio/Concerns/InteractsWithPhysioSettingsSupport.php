<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

trait InteractsWithPhysioSettingsSupport
{
    protected function refreshTherapistProfileRelations(): void
    {
        Auth::user()?->load('therapistProfile.locations');
    }

    protected function notifySettingsValidationFailure(ValidationException $e): void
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
}
