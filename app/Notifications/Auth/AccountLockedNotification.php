<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AccountLockedNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
            ->subject('Your TheraLink account was temporarily locked')
            ->greeting('Hello,')
            ->line('We noticed repeated failed login attempts on your TheraLink account.')
            ->line('For your protection, sign-in has been temporarily locked.')
            ->line('If this was you, wait a few minutes and try again. If not, contact your administrator.')
            ->salutation('— The TheraLink Team');
    }
}
