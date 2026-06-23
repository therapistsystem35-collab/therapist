<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\WhatsAppChannel;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Automation\Services\NotificationDispatcher;
use Illuminate\Support\ServiceProvider;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IMessageChannel::class, WhatsAppChannel::class);
        $this->app->bind(INotificationDispatcher::class, NotificationDispatcher::class);
    }
}
