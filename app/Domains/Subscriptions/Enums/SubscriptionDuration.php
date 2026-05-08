<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Enums;

enum SubscriptionDuration: int
{
    case ThreeMonths = 3;
    case SixMonths = 6;
    case TwelveMonths = 12;
}
