<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /** @use HasFactory<\Database\Factories\SubscriptionPlanFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\SubscriptionPlanFactory
    {
        return \Database\Factories\SubscriptionPlanFactory::new();
    }

    protected $fillable = [
        'name',
        'price',
        'max_patients',
        'max_storage_mb',
        'desc',
        'is_active',
        'has_1_month',
        'has_3_month',
        'has_6_month',
        'has_12_month',
        'duration_days',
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
            'has_3_month' => 'boolean',
            'has_6_month' => 'boolean',
            'has_12_month' => 'boolean',
            'duration_days' => 'integer',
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

    public function hasAnalyticsMetric(string $key): bool
    {
        return in_array($key, ($this->features ?? [])['analytics_metrics'] ?? [], true);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(DiscountSubscriptionPlan::class, 'subscription_plan_id');
    }
}
