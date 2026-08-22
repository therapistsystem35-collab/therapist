<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Enums;

enum WhishPaymentPurpose: string
{
    case AdminTest = 'admin_test';
    case Subscription = 'subscription';
}
