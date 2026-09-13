<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Subscriptions\Actions\QueueSubscriptionExpiryWhatsAppMessagesAction;
use Illuminate\Console\Command;

final class SendSubscriptionExpiryWhatsAppCommand extends Command
{
    protected $signature = 'theralink:send-subscription-expiry-whatsapp';

    protected $description = 'Queues therapist WhatsApp alerts for subscriptions expiring in less than 24 hours.';

    public function handle(QueueSubscriptionExpiryWhatsAppMessagesAction $action): int
    {
        $result = $action->execute();

        if ($result['skipped']) {
            $this->info((string) $result['skip_reason']);

            return self::SUCCESS;
        }

        $this->info("Queued {$result['queued']} subscription expiry WhatsApp message(s).");

        return self::SUCCESS;
    }
}
