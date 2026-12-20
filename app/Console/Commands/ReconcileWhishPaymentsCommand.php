<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use Illuminate\Console\Command;

class ReconcileWhishPaymentsCommand extends Command
{
    protected $signature = 'theralink:reconcile-whish-payments';

    protected $description = 'Re-checks unconfirmed Whish subscription payments of the last 7 days.';

    public function handle(WhishPayClient $client, WhishCheckoutService $checkout): int
    {
        if (! $client->isConfigured()) {
            $this->info('Whish Pay is not configured. Skipping.');

            return self::SUCCESS;
        }

        $result = $checkout->recheckPendingSubscriptions();
        $checkout->resendUnsentConfirmations();

        $this->info("Re-checked {$result['checked']} Whish payment(s), {$result['failed']} failed.");

        return self::SUCCESS;
    }
}
