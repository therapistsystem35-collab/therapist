<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Automation\Actions\CheckWhatsAppQualityAction;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Support\WhatsAppProvider;
use Illuminate\Console\Command;

/**
 * Hourly, and after a quality webhook (CheckWhatsAppQualityJob): reads the WhatsApp sender's
 * quality rating from Graph and alerts the admin when it drops. Read only on Meta's side.
 */
final class WhatsAppCheckQualityCommand extends Command
{
    protected $signature = 'whatsapp:check-quality';

    protected $description = 'Read the WhatsApp sender quality rating from Meta and alert the admin when it drops';

    public function handle(CheckWhatsAppQualityAction $action): int
    {
        if (! WhatsAppProvider::isMeta()) {
            $this->line('WHATSAPP_PROVIDER is not meta; nothing to check.');

            return self::SUCCESS;
        }

        try {
            $rating = $action->execute();
        } catch (MetaWhatsAppApiException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Quality rating: '.($rating ?? 'not returned').'.');

        return self::SUCCESS;
    }
}
