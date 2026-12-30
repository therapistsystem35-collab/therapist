<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected static function newFactory(): SubscriptionPlanFactory
    {
        return SubscriptionPlanFactory::new();
    }

    protected $fillable = [
        'name',
        'price',
        'max_patients',
        'max_storage_mb',
        'desc',
        'is_active',
        'has_1_month',
        'has_12_month',
        'duration_days',
        'is_free_trial',
        'features',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'is_active' => 'boolean',
            'max_patients' => 'integer',
            'max_storage_mb' => 'integer',
            'has_1_month' => 'boolean',
            'has_12_month' => 'boolean',
            'duration_days' => 'integer',
            'is_free_trial' => 'boolean',
            'features' => 'array',
        ];
    }

    public function hasAutomation(): bool
    {
        return (bool) (($this->features ?? [])['automation_enabled'] ?? false);
    }

    public function analyticsExportsEnabled(): bool
    {
        return (bool) (($this->features ?? [])['analytics_exports_enabled'] ?? false);
    }

    /**
     * Patient record, case report, income statement and appointment schedule
     * exports. Absent means granted: the lever is new, every plan saved
     * before it had these exports, and this release takes nothing away. So
     * a deploy that runs ahead of its migration cannot switch them off.
     */
    public function documentExportsEnabled(): bool
    {
        return (bool) (($this->features ?? [])['document_exports_enabled'] ?? true);
    }

    /** Online booking. Absent means off: no plan had it before the lever existed. */
    public function onlineBookingEnabled(): bool
    {
        return (bool) (($this->features ?? [])['online_booking_enabled'] ?? false);
    }

    /**
     * Default-deny on a malformed list. A features JSON where
     * analytics_metrics is a scalar rather than an array used to raise a
     * TypeError out of in_array(), which 500s the Analysis page, every
     * analytics export and the daily briefing. The admin form cannot produce
     * that shape, but a direct write or a bad migration can.
     */
    public function hasAnalyticsMetric(string $key): bool
    {
        $metrics = ($this->features ?? [])['analytics_metrics'] ?? [];

        if (! is_array($metrics)) {
            return false;
        }

        return in_array($key, $metrics, true);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    /** @return HasMany<DiscountSubscriptionPlan, $this> */
    public function discounts(): HasMany
    {
        return $this->hasMany(DiscountSubscriptionPlan::class, 'subscription_plan_id');
    }
}
