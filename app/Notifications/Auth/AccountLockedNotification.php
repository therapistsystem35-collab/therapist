<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Notifications\Auth\Mail\AccountLockedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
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
    public function toMail($notifiable): AccountLockedMail
    {
        return (new AccountLockedMail)->to($notifiable->routeNotificationFor('mail', $this));
    }
}
