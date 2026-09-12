<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

/**
 * Admin plan-modal payload after Livewire field validation (blank extras nulled).
 */
final readonly class AssignPlanSubscriptionWithOptionalExtraDaysData
{
    /**
     * @param  array{
     *     plan_id: mixed,
     *     duration_months?: mixed,
     *     include_discount?: mixed,
     *     discount_id?: mixed,
     *     custom_discount_percent?: mixed,
     *     extra_days?: mixed,
     *     extra_days_notes?: mixed
     * }  $formData
     */
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public array $formData,
    ) {}
}
