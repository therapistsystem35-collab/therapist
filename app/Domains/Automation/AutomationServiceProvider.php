<?php

declare(strict_types=1);

namespace App\Domains\Automation;

use App\Domains\Automation\Channels\GuardedMessageChannel;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\Channels\QueueingMessageChannel;
use App\Domains\Automation\Clients\MetaGraphWhatsAppClient;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Repositories\OutboundMessageReadRepository;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Repositories\WhatsAppLogBackfillSourceRepository;
use App\Domains\Automation\Repositories\WhatsAppOrphanEventRepository;
use App\Domains\Automation\Repositories\WhatsAppRecipientWindow;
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
        // Every send goes through the shared budget (GuardedMessageChannel) into the Meta Cloud API.
        $this->app->bind(IMessageChannel::class, fn (Application $app): IMessageChannel => new GuardedMessageChannel(
            $app->make(MetaWhatsAppChannel::class),
            $app->make(WhatsAppSendBudget::class),
            $app->make(WhatsAppRecipientHash::class),
        ));
        $this->app->bind(IOutboundMessageRepository::class, OutboundMessageRepository::class);
    }

    public function boot(): void
    {
        if (! $this->app->isProduction()) {
            return;
        }

        // Image builds run composer's post-autoload-dump artisan scripts with no env vars; skip the guard there only.
        if ($this->app->runningInConsole() && array_intersect(['package:discover', 'filament:upgrade'], $_SERVER['argv'] ?? []) !== []) {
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
}
