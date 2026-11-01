<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\GuardedMessageChannel;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\Channels\QueueingMessageChannel;
use App\Domains\Automation\Channels\TwilioWhatsAppChannel;
use App\Domains\Automation\Clients\MetaGraphWhatsAppClient;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Channels\IQueueableMessageChannel;
use App\Domains\Automation\Interface\Clients\IMetaWhatsAppClient;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Interface\Repositories\IWhatsAppRecipientWindow;
use App\Domains\Automation\Repositories\OutboundMessageRepository;
use App\Domains\Automation\Repositories\WhatsAppRecipientWindow;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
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

        // WHATSAPP_PROVIDER picks Twilio or Meta. Resolved per use so config changes apply. Every
        // send goes through the shared budget (GuardedMessageChannel) whichever provider is bound.
        $this->app->bind(IMessageChannel::class, fn (Application $app): IMessageChannel => new GuardedMessageChannel(
            WhatsAppProvider::isMeta()
                ? $app->make(MetaWhatsAppChannel::class)
                : new TwilioWhatsAppChannel(
                    client: $app->make(Client::class),
                    outbound: $app->make(IOutboundMessageRepository::class),
                ),
            $app->make(WhatsAppSendBudget::class),
            $app->make(WhatsAppRecipientHash::class),
        ));

        $this->app->bind(IQueueableMessageChannel::class, QueueingMessageChannel::class);
        $this->app->bind(IMetaWhatsAppClient::class, MetaGraphWhatsAppClient::class);
        $this->app->bind(IOutboundMessageRepository::class, OutboundMessageRepository::class);
        $this->app->bind(IWhatsAppRecipientWindow::class, WhatsAppRecipientWindow::class);
    }

    public function boot(): void
    {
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
}
