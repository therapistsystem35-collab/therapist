<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Subscriptions\Actions\SendSubscriptionExpiryNotificationsAction;
use Illuminate\Console\Command;

class CheckSubscriptionExpiryCommand extends Command
{
    protected $signature = 'theralink:check-subscription-expiry';

    protected $description = 'Sends in-app notifications for subscription expiry at 7d, 1d, and past-due.';

    public function handle(SendSubscriptionExpiryNotificationsAction $action): int
    {
        $result = $action->execute();

        if ($result->skipped) {
            if (str_contains((string) $result->skipReason, 'No admin')) {
                $this->warn((string) $result->skipReason);
            } else {
                $this->info((string) $result->skipReason);
            }

            return self::SUCCESS;
        }

        $this->info("Sent {$result->notified} subscription expiry notification(s).");

        return self::SUCCESS;
    }
}
