<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\WhatsAppChannel;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Repositories\OutboundMessageRepository;
use Illuminate\Support\ServiceProvider;
use Twilio\Rest\Client;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, static function (): Client {
            return new Client(
                (string) config('services.twilio.sid'),
                (string) config('services.twilio.token'),
            );
        });

        $this->app->singleton(IMessageChannel::class, static function ($app): WhatsAppChannel {
            return new WhatsAppChannel(
                client: $app->make(Client::class),
                outbound: $app->make(IOutboundMessageRepository::class),
            );
        });

        $this->app->bind(IOutboundMessageRepository::class, OutboundMessageRepository::class);
    }
}
