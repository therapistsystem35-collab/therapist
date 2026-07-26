<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Enums;

enum AddonStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
