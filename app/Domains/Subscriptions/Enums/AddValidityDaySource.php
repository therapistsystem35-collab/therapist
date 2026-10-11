<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Enums;

enum AddValidityDaySource: string
{
    case Manual = 'manual';
    case AutoGrace = 'auto_grace';
    case ReferralGift = 'referral_gift';
    case CancellationGrace = 'cancellation_grace';
    case PlanExtraDays = 'plan_extra_days';
}
