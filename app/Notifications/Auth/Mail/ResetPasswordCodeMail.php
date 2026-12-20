<?php

declare(strict_types=1);

namespace App\Notifications\Auth\Mail;

use App\Core\Mail\ReactMailable;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The password reset code (ResetPasswordNotification, resources/js/mail/AuthMails.tsx). Always in English, as before.
 */
final class ResetPasswordCodeMail extends ReactMailable
{
    public function __construct(
        public readonly string $otp,
    ) {
        $this->locale('en');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.reset_code.subject', [], 'en'));
    }

    protected function template(): string
    {
        return 'reset-code';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'appUrl' => (string) config('app.url'),
            'year' => (int) now()->year,
            'code' => $this->otp,
        ];
    }
}
