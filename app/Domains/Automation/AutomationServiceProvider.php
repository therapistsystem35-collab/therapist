<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\GuardedMessageChannel;
use App\Domains\Automation\Channels\LogMessageChannel;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Repositories\OutboundMessageRepository;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // MESSAGE_CHANNEL=log records messages without contacting Meta. Unset/default behavior
        // remains the guarded Meta Cloud API path.
        $this->app->bind(IMessageChannel::class, fn (Application $app): IMessageChannel => self::usesLogChannel()
            ? $app->make(LogMessageChannel::class)
            : new GuardedMessageChannel(
                $app->make(MetaWhatsAppChannel::class),
                $app->make(WhatsAppSendBudget::class),
                $app->make(WhatsAppRecipientHash::class),
            ));
        $this->app->bind(IOutboundMessageRepository::class, OutboundMessageRepository::class);
    }

    public function boot(): void
    {
        if (self::usesLogChannel() && $this->app->isProduction()) {
            throw new RuntimeException('MESSAGE_CHANNEL=log is not allowed in production: patients would never receive their messages. Set MESSAGE_CHANNEL=whatsapp.');
        }

        if (! $this->app->isProduction()) {
            return;
        }

        // Image builds run composer's post-autoload-dump artisan scripts with no env vars; skip the guard there only.
        if ($this->app->runningInConsole() && array_intersect(['package:discover'], $_SERVER['argv'] ?? []) !== []) {
            return;
        }

        $missing = array_keys(array_filter([
            'META_WA_ACCESS_TOKEN' => config('services.meta_whatsapp.access_token'),
            'META_WA_PHONE_NUMBER_ID' => config('services.meta_whatsapp.phone_number_id'),
            'META_APP_SECRET' => config('services.meta_whatsapp.app_secret'),
        ], static fn (mixed $value): bool => trim((string) $value) === ''));

        if ($missing !== []) {
            throw new RuntimeException('WhatsApp needs '.implode(', ', $missing).' in production.');
        }
    }

    private static function usesLogChannel(): bool
    {
        return config('services.message_channel') === 'log';
    }
}
