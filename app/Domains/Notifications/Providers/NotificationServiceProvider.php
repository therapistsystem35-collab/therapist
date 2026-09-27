<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Providers;

use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Notifications\Routing\NotificationRouter;
use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Support\ServiceProvider;

final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(INotificationRepository::class, NotificationRepository::class);

        $this->app->singleton(NotificationRouter::class);

        $this->app->bind(INotificationService::class, NotificationService::class);
    }

    public function boot(): void
    {
        //
    }
}
