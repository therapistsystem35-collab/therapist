<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

/**
 * @deprecated Use {@see \App\Domains\Subscriptions\Support\TherapistSubscriptionGuard}
 *             Billing lockout belongs in Subscriptions (Phase 3 cross-domain plan).
 */
class_alias(
    \App\Domains\Subscriptions\Support\TherapistSubscriptionGuard::class,
    \App\Domains\Therapists\Support\TherapistSubscriptionGuard::class,
);
