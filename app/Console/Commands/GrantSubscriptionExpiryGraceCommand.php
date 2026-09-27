<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Subscriptions\Services\SubscriptionExpiryGraceService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Console\Command;

class GrantSubscriptionExpiryGraceCommand extends Command
{
    protected $signature = 'theralink:grant-subscription-expiry-grace';

    protected $description = 'Grants 3-day subscription grace and renewal notice when expiry is today or tomorrow.';

    public function __construct(
        private readonly SubscriptionExpiryGraceService $graceService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $adminUser = User::query()->where('role', UserRole::Admin->value)->first();

        if ($adminUser === null) {
            $this->warn('No admin user found. Skipping.');

            return self::SUCCESS;
        }

        $result = $this->graceService->process((int) $adminUser->id);

        $this->info("Granted grace for {$result['processed']} therapist(s), skipped {$result['skipped']}.");

        return self::SUCCESS;
    }
}
