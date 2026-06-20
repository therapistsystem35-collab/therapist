<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Login;

final class UpdateLastLoginAt
{
    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $user->forceFill(['last_login_at' => now()])->save();
    }
}
