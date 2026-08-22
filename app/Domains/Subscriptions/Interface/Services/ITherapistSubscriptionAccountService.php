<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Users\Models\User;

interface ITherapistSubscriptionAccountService
{
    /**
     * @return array{
     *     has_active_subscription: bool,
     *     subscription_ends_at: string|null,
     *     subscription_ends_at_label: string|null,
     *     days_remaining: int|null,
     *     can_cancel_subscription: bool,
     *     is_cancelled_grace_period: bool,
     *     cancellation_grace_ends_at_label: string,
     *     current_plan: array{
     *         plan_name: string,
     *         duration_months: int|null,
     *         duration_label: string,
     *         total_price_label: string,
     *         display_price_label: string,
     *         supporting_price_label: string,
     *         status_label: string,
     *         registered_at_label: string,
     *         max_patients: int|null,
     *         max_storage_label: string|null,
     *     }|null,
     * }
     */
    public function buildAccountContext(User $therapistUser): array;
}
