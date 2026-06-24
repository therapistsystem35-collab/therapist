<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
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
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your TheraLink Verification Code')
            ->greeting('Hello,')
            ->line("Your TheraLink password reset code is: **{$this->otp}**")
            ->line('This code expires in 10 minutes. Do not share it with anyone.')
            ->line('If you did not request this, ignore this message.')
            ->salutation('— The TheraLink Team');
    }
}
