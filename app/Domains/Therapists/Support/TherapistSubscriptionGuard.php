<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;

/**
 * @deprecated Use {@see TherapistSubscriptionGuard}
 *             Billing lockout belongs in Subscriptions (Phase 3 cross-domain plan).
 */
class_alias(
    TherapistSubscriptionGuard::class,
    \App\Domains\Therapists\Support\TherapistSubscriptionGuard::class,
);
