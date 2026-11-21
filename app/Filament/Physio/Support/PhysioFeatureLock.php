<?php

declare(strict_types=1);

namespace App\Filament\Physio\Support;

use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Subscriptions\Support\FeatureUpgradeHints;

/**
 * Is a plan-gated Physio page locked for the signed-in therapist, and which plan unlocks it?
 *
 * The one answer for both the page's lock screen and its sidebar item, so the two cannot drift.
 * One instance per HTTP request (kept on the request, so a later request, including a later
 * Livewire round trip, always reads the plan afresh): the therapist's subscription is read once
 * however many gated items the sidebar shows, and the plan catalogue at most once.
 */
final class PhysioFeatureLock
{
    private const string REQUEST_ATTRIBUTE = 'physio.feature-lock';

    /** @var array<string, bool> */
    private array $locked = [];

    /** @var array<string, string|null> */
    private array $plans = [];

    public function __construct(
        private readonly AppointmentReminderEligibility $reminderEligibility,
        private readonly FeatureUpgradeHints $upgradeHints,
    ) {}

    public static function current(): self
    {
        $attributes = request()->attributes;
        $lock = $attributes->get(self::REQUEST_ATTRIBUTE);

        if (! $lock instanceof self) {
            $lock = app(self::class);
            $attributes->set(self::REQUEST_ATTRIBUTE, $lock);
        }

        return $lock;
    }

    /** True when the signed-in therapist's plan does not include the feature (or nobody is signed in). */
    public function locks(PhysioPlanFeature $feature): bool
    {
        $therapistId = (int) auth()->id();

        return $this->locked[$feature->value.':'.$therapistId] ??= match ($feature) {
            PhysioPlanFeature::WhatsAppReminders => ! $this->reminderEligibility->sendsReminders($therapistId),
        };
    }

    /** The cheapest purchasable plan that includes the feature; null when none does (name no plan then). */
    public function unlockingPlan(PhysioPlanFeature $feature): ?string
    {
        // Not ??=: "no plan grants it" (null) is a valid answer worth keeping too.
        if (! array_key_exists($feature->value, $this->plans)) {
            $this->plans[$feature->value] = match ($feature) {
                PhysioPlanFeature::WhatsAppReminders => $this->upgradeHints->planGrantingReminders(),
            };
        }

        return $this->plans[$feature->value];
    }

    /** "Available on the Basic plan", or "Not on your plan" when no plan can be named. */
    public function availabilityText(PhysioPlanFeature $feature): string
    {
        $plan = $this->unlockingPlan($feature);

        return $plan !== null ? 'Available on the '.$plan.' plan' : 'Not on your plan';
    }

    /** "WhatsApp reminders are on the Basic plan.", or "... are not on your plan." when no plan can be named. */
    public function lockedTitle(PhysioPlanFeature $feature): string
    {
        $plan = $this->unlockingPlan($feature);

        return $plan !== null
            ? $feature->label().' are on the '.$plan.' plan.'
            : $feature->label().' are not on your plan.';
    }
}
