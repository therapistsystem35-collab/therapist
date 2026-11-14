<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Filament\Physio\Support\PhysioFeatureLock;
use App\Filament\Physio\Support\PhysioPlanFeature;
use Filament\Navigation\NavigationItem;

/**
 * For a Physio page whose whole content sits behind one plan feature. The page names the feature;
 * its lock screen asks isPlanFeatureLocked() / planFeatureUnlockingPlan(), and its sidebar item
 * gets the same answer through Filament's navigation badge: the plan name as the badge, the
 * availability text as the badge tooltip, and data-plan-locked on the item, which the LaralCN
 * sidebar (filament.shared.laralcn.sidebar-nav-item) draws as a lock and a plan pill. The item
 * still links to the page (its lock screen, for a new tab or without JS), but a plain click opens
 * the upsell dialog instead, filled from the data-plan-lock-* attributes set here.
 */
trait LocksBehindPlanFeature
{
    abstract public static function gatedPlanFeature(): PhysioPlanFeature;

    public static function isPlanFeatureLocked(): bool
    {
        return PhysioFeatureLock::current()->locks(static::gatedPlanFeature());
    }

    public static function planFeatureUnlockingPlan(): ?string
    {
        return PhysioFeatureLock::current()->unlockingPlan(static::gatedPlanFeature());
    }

    /** The plan pill: the unlocking plan's name, or "Locked" when no plan can be named. */
    public static function getNavigationBadge(): ?string
    {
        if (! static::isPlanFeatureLocked()) {
            return null;
        }

        return static::planFeatureUnlockingPlan() ?? 'Locked';
    }

    /**
     * @return string|array<string>|null
     */
    public static function getNavigationBadgeColor(): string|array|null
    {
        return static::isPlanFeatureLocked() ? 'gray' : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return static::isPlanFeatureLocked()
            ? PhysioFeatureLock::current()->availabilityText(static::gatedPlanFeature())
            : null;
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        if (! static::isPlanFeatureLocked()) {
            return $items;
        }

        $feature = static::gatedPlanFeature();
        $lock = PhysioFeatureLock::current();
        $plan = $lock->unlockingPlan($feature);
        $attributes = [
            'data-plan-locked' => 'true',
            // The sidebar upsell dialog's copy (filament.physio.laralcn.plan-lock-dialog).
            'data-plan-lock-title' => $lock->lockedTitle($feature),
            'data-plan-lock-body' => $feature->upsellDescription(),
            'data-plan-lock-chip' => $plan !== null ? $plan.' plan' : 'Locked',
        ];

        return array_map(
            static fn (NavigationItem $item): NavigationItem => $item->extraAttributes($attributes, merge: true),
            $items,
        );
    }
}
