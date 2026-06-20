<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\SmsChannel;
use App\Domains\Automation\Interface\Channels\ISmsChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Automation\Services\NotificationDispatcher;
use Illuminate\Support\ServiceProvider;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ISmsChannel::class, SmsChannel::class);
        $this->app->bind(INotificationDispatcher::class, NotificationDispatcher::class);
    }
}
