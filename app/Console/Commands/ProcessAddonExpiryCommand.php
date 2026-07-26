<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Subscriptions\Addons\Services\AddonExpiryProcessingService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class ProcessAddonExpiryCommand extends Command
{
    protected $signature = 'theralink:process-addon-expiry';

    protected $description = 'Processes AI and other therapist add-on renewals, expiry, and 1-day reminders.';

    public function __construct(
        private readonly AddonExpiryProcessingService $processingService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $result = $this->processingService->process(Carbon::today());

        $this->info(
            "Add-on expiry: notified {$result['notified']}, renewed {$result['renewed']}, expired {$result['expired']}.",
        );

        return self::SUCCESS;
    }
}
