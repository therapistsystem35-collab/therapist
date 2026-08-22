<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Enums;

enum WhishPaymentIntentStatus: string
{
    case Created = 'created';
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
    case Error = 'error';
}
