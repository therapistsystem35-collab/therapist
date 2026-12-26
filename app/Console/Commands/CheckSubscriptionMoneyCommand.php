<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Subscriptions\Services\SubscriptionMoneyCheck;
use Illuminate\Console\Command;

class CheckSubscriptionMoneyCommand extends Command
{
    protected $signature = 'theralink:check-subscription-money';

    protected $description = 'Check the seven subscription money rules across the database (read only)';

    public function handle(SubscriptionMoneyCheck $check): int
    {
        $violations = $check->violations();

        foreach ($violations as $rule => $lines) {
            $this->line(sprintf('Rule %d: %s', $rule, $lines === [] ? 'holds' : count($lines).' violation(s)'));

            foreach ($lines as $line) {
                $this->line('  - '.$line);
            }
        }

        return array_merge(...array_values($violations)) === [] ? self::SUCCESS : self::FAILURE;
    }
}
