<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Notifications\Auth\Mail\ResetPasswordCodeMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $otp,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): ResetPasswordCodeMail
    {
        return (new ResetPasswordCodeMail($this->otp))->to($notifiable->routeNotificationFor('mail', $this));
    }
}
