<?php

declare(strict_types=1);

namespace App\Notifications\Auth\Mail;

use App\Core\Mail\ReactMailable;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The account lockout notice (AccountLockedNotification, resources/js/mail/AuthMails.tsx). Always in English, as before.
 */
final class AccountLockedMail extends ReactMailable
{
    public function __construct()
    {
        $this->locale('en');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.account_locked.subject', [], 'en'));
    }

    protected function template(): string
    {
        return 'account-locked';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'appUrl' => (string) config('app.url'),
            'year' => (int) now()->year,
        ];
    }
}
