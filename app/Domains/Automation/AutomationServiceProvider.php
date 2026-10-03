<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\LogMessageChannel;
use App\Domains\Automation\Channels\WhatsAppChannel;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // MESSAGE_CHANNEL=log writes messages to the "messages" log instead of
        // sending them (spec 12.3.2). Resolved per use so config changes apply.
        $this->app->bind(IMessageChannel::class, fn (Application $app): IMessageChannel => self::usesLogChannel()
            ? $app->make(LogMessageChannel::class)
            : $app->make(WhatsAppChannel::class));
    }

    public function boot(): void
    {
        if (self::usesLogChannel() && $this->app->isProduction()) {
            throw new RuntimeException('MESSAGE_CHANNEL=log is not allowed in production: patients would never receive their messages. Set MESSAGE_CHANNEL=whatsapp.');
        }
    }

    private static function usesLogChannel(): bool
    {
        return config('services.message_channel') === 'log';
    }
}
