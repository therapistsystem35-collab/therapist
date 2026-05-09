<?php

namespace App\Domains\Subscriptions\Models;

use App\Domains\Subscriptions\Enums\BillingCycle;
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
        'currency',
        'billing_cycle',
        'max_patients',
        'max_documents',
        'max_templates',
        'max_storage_mb',
        'max_workout_sessions_per_month',
        'desc',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'billing_cycle' => BillingCycle::class,
            'is_active' => 'boolean',
            'max_patients' => 'integer',
            'max_documents' => 'integer',
            'max_templates' => 'integer',
            'max_storage_mb' => 'integer',
            'max_workout_sessions_per_month' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }
}
