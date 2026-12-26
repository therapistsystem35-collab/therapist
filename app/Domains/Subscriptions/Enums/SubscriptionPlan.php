<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Enums;

enum SubscriptionPlan: string
{
    case Basic = 'basic';

    public function label(): string
    {
        return match ($this) {
            self::Basic => 'Basic',
        };
    }
}
