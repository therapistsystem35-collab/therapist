<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

/**
 * What an admin plan/duration edit changed. The caller saves $profileUpdates on the profile and,
 * only after that write, announces the entitlement change, so listeners read the final state.
 */
readonly class ApplyTherapistSubscriptionChangesResult
{
    /**
     * @param  array<string, mixed>  $profileUpdates  Profile attribute overrides (e.g. subscription_ends_at)
     * @param  bool  $entitlementChanged  The plan changed, or the new end date lifts a hard lockout
     */
    public function __construct(
        public array $profileUpdates,
        public bool $entitlementChanged,
    ) {}

    public static function none(): self
    {
        return new self([], false);
    }
}
