<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

trait NotifiesWithFilament
{
    protected function notifySuccess(string $message): void
    {
        Notification::make()
            ->title($message)
            ->success()
            ->send();
    }

    protected function notifyError(string $message): void
    {
        Notification::make()
            ->title($message)
            ->danger()
            ->send();
    }

    protected function notifyWarning(string $message): void
    {
        Notification::make()
            ->title($message)
            ->warning()
            ->send();
    }

    /**
     * User-facing failure + persist via Laravel report() → system_errors.
     */
    protected function notifyAndReportError(string $userMessage, Throwable $exception): void
    {
        report($exception);
        $this->notifyError($userMessage);
    }

    protected function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(3)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }
}
