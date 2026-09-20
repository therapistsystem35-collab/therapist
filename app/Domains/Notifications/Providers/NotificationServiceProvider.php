<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Providers;

use App\Domains\Notifications\Routing\NotificationRouter;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;

final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NotificationRouter::class);

    }

    public function boot(): void
    {
        // channels.php may be root-owned from artisan publish; register here too.
        Broadcast::channel('App.Domains.Users.Models.User.{id}', function (User $user, int|string $id): bool {
            return (int) $user->id === (int) $id;
        });
    }
}
