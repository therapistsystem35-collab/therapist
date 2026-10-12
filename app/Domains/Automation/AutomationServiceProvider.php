<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\WhatsAppChannel;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use Illuminate\Support\ServiceProvider;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IMessageChannel::class, WhatsAppChannel::class);
        $this->app->bind(\App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository::class, \App\Domains\Automation\Repositories\OutboundMessageRepository::class);
    }
}
