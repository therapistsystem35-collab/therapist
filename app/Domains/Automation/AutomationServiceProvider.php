<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\LogMessageChannel;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\Channels\TwilioWhatsAppChannel;
use App\Domains\Automation\Clients\MetaGraphWhatsAppClient;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Clients\IMetaWhatsAppClient;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Interface\Repositories\IWhatsAppMessageRepository;
use App\Domains\Automation\Repositories\OutboundMessageRepository;
use App\Domains\Automation\Repositories\WhatsAppMessageRepository;
use App\Domains\Automation\Support\WhatsAppProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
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

        // MESSAGE_CHANNEL=log writes messages to the "messages" log instead of
        // sending them (spec 12.3.2). Otherwise WHATSAPP_PROVIDER picks Twilio
        // or Meta. Resolved per use so config changes apply.
        $this->app->bind(IMessageChannel::class, fn (Application $app): IMessageChannel => match (true) {
            self::usesLogChannel() => $app->make(LogMessageChannel::class),
            WhatsAppProvider::isMeta() => $app->make(MetaWhatsAppChannel::class),
            default => new TwilioWhatsAppChannel(
                client: $app->make(Client::class),
                outbound: $app->make(IOutboundMessageRepository::class),
            ),
        });

        $this->app->bind(IMetaWhatsAppClient::class, MetaGraphWhatsAppClient::class);
        $this->app->bind(IOutboundMessageRepository::class, OutboundMessageRepository::class);
        $this->app->bind(IWhatsAppMessageRepository::class, WhatsAppMessageRepository::class);
    }

    public function boot(): void
    {
        if (self::usesLogChannel() && $this->app->isProduction()) {
            throw new RuntimeException('MESSAGE_CHANNEL=log is not allowed in production: patients would never receive their messages. Set MESSAGE_CHANNEL=whatsapp.');
        }

        $provider = WhatsAppProvider::current();

        if (! WhatsAppProvider::isKnown($provider)) {
            throw new RuntimeException("WHATSAPP_PROVIDER={$provider} is not supported. Use twilio or meta.");
        }

        if ($provider === WhatsAppProvider::META && $this->app->isProduction()) {
            $missing = array_keys(array_filter([
                'META_WA_ACCESS_TOKEN' => config('services.meta_whatsapp.access_token'),
                'META_WA_PHONE_NUMBER_ID' => config('services.meta_whatsapp.phone_number_id'),
                'META_APP_SECRET' => config('services.meta_whatsapp.app_secret'),
            ], static fn (mixed $value): bool => trim((string) $value) === ''));

            if ($missing !== []) {
                throw new RuntimeException('WHATSAPP_PROVIDER=meta needs '.implode(', ', $missing).' in production. Set them or switch back to WHATSAPP_PROVIDER=twilio.');
            }
        }
    }

    private static function usesLogChannel(): bool
    {
        return config('services.message_channel') === 'log';
    }
}
